<?php

namespace App\Http\Controllers\Ai;

use App\Ai\AiToolExecutor;
use App\Ai\AiToolRegistry;
use App\Http\Controllers\Controller;
use Illuminate\Http\Client\Response;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class AiChatController extends Controller
{
    private const GEMINI_URL = 'https://generativelanguage.googleapis.com/v1beta/models/gemini-2.5-flash:generateContent';

    private const MAX_TURNS = 8;

    private const MAX_HISTORY_MESSAGES = 20;

    // Gemini free-tier daily limits
    private const DAILY_REQUEST_LIMIT = 1500;

    private const DAILY_TOKEN_LIMIT = 1_000_000;

    public function chat(Request $request): JsonResponse
    {
        $request->validate(['messages' => 'required|array|min:1']);

        $user = $request->user();
        $school = app()->bound('tenancy.school') ? app('tenancy.school') : null;
        $apiKey = config('services.gemini.key');

        if (empty($apiKey)) {
            return response()->json(['error' => 'AI service is not configured yet.'], 503);
        }

        $tools = AiToolRegistry::toolsFor($user);
        $systemPrompt = AiToolRegistry::systemPrompt($user, $school);
        $executor = new AiToolExecutor($user);

        // Keep only the last N user/assistant messages to avoid token bloat on long conversations
        $incoming = collect($request->input('messages'))->takeLast(self::MAX_HISTORY_MESSAGES);

        // Convert frontend messages [{role, content}] to Gemini format [{role, parts:[{text}]}]
        $history = $incoming->map(fn ($m) => [
            'role' => $m['role'] === 'assistant' ? 'model' : 'user',
            'parts' => [['text' => $m['content']]],
        ])->toArray();

        // Quota tracking keys scoped to this API key (one key = one school typically)
        $quotaKey = 'gemini_quota_'.date('Y-m-d').'_'.substr(md5($apiKey), 0, 8);
        $quota = Cache::get($quotaKey, ['requests' => 0, 'tokens' => 0]);

        $tokensThisRequest = 0;

        // Agentic loop: Gemini may request tool calls before giving a final answer
        for ($turn = 0; $turn < self::MAX_TURNS; $turn++) {
            $payload = [
                'systemInstruction' => ['parts' => [['text' => $systemPrompt]]],
                'contents' => $history,
                'tools' => [['functionDeclarations' => $tools]],
                'generationConfig' => ['maxOutputTokens' => 2048, 'temperature' => 0.2],
            ];

            $response = $this->callGemini($apiKey, $payload);

            if ($response === null) {
                if ($this->lastGeminiStatus === 429) {
                    return response()->json(['error' => 'Daily AI quota reached. The free-tier limit of 1,500 requests per day has been exceeded. Please try again tomorrow.'], 429);
                }

                return response()->json(['error' => 'AI service temporarily unavailable. Please try again in a moment.'], 502);
            }

            $body = $response->json();

            // Accumulate token usage from Gemini's usageMetadata
            $usage = $body['usageMetadata'] ?? [];
            $tokensThisRequest += (int) ($usage['totalTokenCount'] ?? 0);

            $candidate = $body['candidates'][0] ?? null;
            $content = $candidate['content'] ?? null;

            if (! $content) {
                $finishReason = $candidate['finishReason'] ?? 'UNKNOWN';
                Log::warning('Gemini empty content', ['finishReason' => $finishReason, 'candidate' => $candidate]);

                return response()->json(['reply' => 'I could not generate a response. Please try rephrasing your question.']);
            }

            // Check if Gemini wants to call functions
            $functionCalls = collect($content['parts'] ?? [])->filter(fn ($p) => isset($p['functionCall']));

            if ($functionCalls->isEmpty()) {
                // Final text answer — update quota and return with usage stats
                $quota['requests'] += 1;
                $quota['tokens'] += $tokensThisRequest;
                Cache::put($quotaKey, $quota, now()->endOfDay());

                $text = collect($content['parts'] ?? [])
                    ->filter(fn ($p) => isset($p['text']))
                    ->pluck('text')
                    ->join("\n");

                return response()->json([
                    'reply' => $text ?: 'No response generated.',
                    'usage' => [
                        'requests_today' => $quota['requests'],
                        'requests_limit' => self::DAILY_REQUEST_LIMIT,
                        'tokens_today' => $quota['tokens'],
                        'tokens_limit' => self::DAILY_TOKEN_LIMIT,
                        'tokens_this_message' => $tokensThisRequest,
                    ],
                ]);
            }

            // Gemini returns functionCall.args as {} which PHP decodes as [].
            // When we replay the model turn in history, [] re-encodes as a JSON
            // array and Gemini rejects it — it must be a JSON object (Struct).
            $sanitisedParts = array_map(function ($part) {
                if (isset($part['functionCall']['args']) && $part['functionCall']['args'] === []) {
                    $part['functionCall']['args'] = (object) [];
                }

                return $part;
            }, $content['parts']);

            $history[] = ['role' => 'model', 'parts' => $sanitisedParts];

            $resultParts = $functionCalls->map(function ($part) use ($executor) {
                $call = $part['functionCall'];
                $result = $executor->execute($call['name'], (array) ($call['args'] ?? []));

                return [
                    'functionResponse' => [
                        'name' => $call['name'],
                        // Gemini requires response to be a JSON object (Struct), never an array.
                        // Indexed PHP arrays encode as JSON arrays and Gemini rejects them.
                        'response' => $this->toJsonObject($result),
                    ],
                ];
            })->values()->toArray();

            $history[] = ['role' => 'user', 'parts' => $resultParts];
        }

        return response()->json(['reply' => 'I reached the limit while processing your request. Please try a simpler question.']);
    }

    /**
     * Call Gemini with up to 2 retries on transient failures (429 / 5xx).
     * Returns the Response on success, or null. Sets $this->lastGeminiStatus on failure.
     */
    private int $lastGeminiStatus = 0;

    private function callGemini(string $apiKey, array $payload): ?Response
    {
        $attempts = 3;
        $delay = 1;

        for ($i = 0; $i < $attempts; $i++) {
            $response = Http::withQueryParameters(['key' => $apiKey])
                ->timeout(60)
                ->post(self::GEMINI_URL, $payload);

            if ($response->successful()) {
                return $response;
            }

            $status = $response->status();
            $this->lastGeminiStatus = $status;
            Log::error('Gemini API error', ['attempt' => $i + 1, 'status' => $status, 'body' => $response->body()]);

            // Bail immediately on client errors
            if (in_array($status, [400, 401, 403])) {
                return null;
            }

            if ($i < $attempts - 1) {
                sleep($delay);
                $delay *= 2;
            }
        }

        return null;
    }

    /**
     * Ensure a tool result is always a JSON object when serialised.
     * Gemini's functionResponse.response must be a Struct (JSON object {}),
     * never a JSON array []. Indexed PHP arrays become JSON arrays, so we
     * wrap them under a "data" key to make them objects.
     */
    private function toJsonObject(array $result): array|object
    {
        if (empty($result)) {
            return (object) [];
        }

        // If the array has sequential integer keys it's a list → wrap it
        if (array_is_list($result)) {
            return ['data' => $result];
        }

        return $result;
    }
}

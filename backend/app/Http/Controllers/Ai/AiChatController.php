<?php

namespace App\Http\Controllers\Ai;

use App\Ai\AiToolExecutor;
use App\Ai\AiToolRegistry;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class AiChatController extends Controller
{
    private const GEMINI_URL = 'https://generativelanguage.googleapis.com/v1beta/models/gemini-3.8-flash:generateContent';

    private const MAX_TURNS = 6;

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

        // Convert frontend messages [{role, content}] to Gemini format [{role, parts:[{text}]}]
        $history = collect($request->input('messages'))->map(fn ($m) => [
            'role' => $m['role'] === 'assistant' ? 'model' : 'user',
            'parts' => [['text' => $m['content']]],
        ])->toArray();

        // Agentic loop: Gemini may request tool calls before giving a final answer
        for ($turn = 0; $turn < self::MAX_TURNS; $turn++) {
            $payload = [
                'systemInstruction' => ['parts' => [['text' => $systemPrompt]]],
                'contents' => $history,
                'tools' => [['functionDeclarations' => $tools]],
                'generationConfig' => ['maxOutputTokens' => 1024, 'temperature' => 0.3],
            ];

            $response = Http::withQueryParameters(['key' => $apiKey])
                ->timeout(30)
                ->post(self::GEMINI_URL, $payload);

            if ($response->failed()) {
                Log::error('Gemini API error', ['status' => $response->status(), 'body' => $response->body()]);

                return response()->json(['error' => 'AI service temporarily unavailable. Please try again.'], 502);
            }

            $body = $response->json();
            $candidate = $body['candidates'][0] ?? null;
            $content = $candidate['content'] ?? null;

            if (! $content) {
                return response()->json(['reply' => 'I could not generate a response. Please try rephrasing your question.']);
            }

            // Check if Gemini wants to call functions
            $functionCalls = collect($content['parts'] ?? [])->filter(fn ($p) => isset($p['functionCall']));

            if ($functionCalls->isEmpty()) {
                // Final text answer
                $text = collect($content['parts'] ?? [])
                    ->filter(fn ($p) => isset($p['text']))
                    ->pluck('text')
                    ->join("\n");

                return response()->json(['reply' => $text ?: 'No response generated.']);
            }

            // Execute each function call and add results back to the conversation
            $history[] = ['role' => 'model', 'parts' => $content['parts']];

            $resultParts = $functionCalls->map(function ($part) use ($executor) {
                $call = $part['functionCall'];
                $result = $executor->execute($call['name'], $call['args'] ?? []);

                return [
                    'functionResponse' => [
                        'name' => $call['name'],
                        'response' => $result,
                    ],
                ];
            })->values()->toArray();

            $history[] = ['role' => 'user', 'parts' => $resultParts];
        }

        return response()->json(['reply' => 'I reached the limit while processing your request. Please try a simpler question.']);
    }
}

<?php

namespace App\Http\Controllers\Identity;

use App\Http\Controllers\Controller;
use App\Models\IdentityCard;
use App\Models\School;
use App\Services\Identity\IdentityPhoto;
use App\Services\Identity\IdentityProfile;
use App\Services\TenancyManager;
use App\Support\SchoolLetterhead;
use Illuminate\Http\JsonResponse;

/**
 * What anyone scanning a card's QR code sees. No sign-in: the unguessable token on the card is the key.
 * A card that is not valid reveals nothing about the person.
 */
class VerifyController extends Controller
{
    public function __invoke(TenancyManager $tenancy, string $school, string $token): JsonResponse
    {
        $record = School::where('slug', $school)->first();
        if (! $record?->database || ! preg_match('/^[a-f0-9]{40}$/D', $token)) {
            return $this->notFound();
        }

        $started = ! $tenancy->isInitialized();
        if ($started) {
            $tenancy->initialize($record);
        }

        try {
            $card = IdentityCard::where('token_hash', hash('sha256', $token))->first();
            if (! $card) {
                return $this->notFound();
            }
            $identity = $card->identity()->with(IdentityProfile::RELATIONS)->first();
            $valid = in_array($card->effective_status, ['printed', 'active'], true)
                && $record->is_active && IdentityProfile::of($identity)['holder_active'];

            $response = [
                'valid' => $valid,
                'status' => $valid ? 'valid' : ($card->effective_status === 'approved' ? 'not_issued' : $card->effective_status),
                'school' => SchoolLetterhead::for($record)['name'],
                'serial_number' => $card->serial_number,
            ];
            if ($valid) {
                $details = $card->snapshot;
                $response += [
                    'full_name' => $details['full_name'], 'number' => $details['number'], 'category' => $details['category'],
                    'designation' => $details['designation'], 'unit' => $details['unit'],
                    'valid_until' => $card->valid_until->toDateString(),
                    'photo' => IdentityPhoto::dataUri('local', $card->photo_path),
                ];
            } elseif (in_array($card->effective_status, ['printed', 'active'], true)) {
                $response['status'] = 'holder_inactive';
            }

            return response()->json($response)->header('Cache-Control', 'no-store');
        } finally {
            if ($started) {
                $tenancy->end();
            }
        }
    }

    private function notFound(): JsonResponse
    {
        return response()->json(['valid' => false, 'status' => 'not_found'], 404)->header('Cache-Control', 'no-store');
    }
}

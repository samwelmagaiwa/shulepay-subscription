<?php

namespace App\Actions;

use App\Models\School;
use App\Models\Subscription;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

final class ActivateSubscription
{
    /**
     * Activate or renew a school's subscription.
     *
     * If the school has an existing subscription that is still active, the
     * expiry is extended from its current end date. Otherwise a fresh period
     * starts from now. In both cases the payment reference and amount are
     * recorded for audit purposes.
     */
    public function execute(
        School $school,
        int $months,
        int $amountCents,
        string $reference,
        string $plan = 'basic',
        string $currency = 'TZS',
    ): Subscription {
        return DB::connection('mysql')->transaction(function () use ($school, $months, $amountCents, $reference, $plan, $currency) {
            $existing = Subscription::where('school_id', $school->id)
                ->orderByDesc('id')
                ->first();

            $now = Carbon::now();

            // Extend from current end date if still in the future, else start fresh
            $startsAt = $now;
            if ($existing && $existing->status === 'active' && $existing->expires_at && $existing->expires_at->isFuture()) {
                $expiresAt = $existing->expires_at->addMonths($months);
            } else {
                $expiresAt = $now->copy()->addMonths($months);
            }

            if ($existing) {
                $existing->update([
                    'plan' => $plan,
                    'status' => 'active',
                    'starts_at' => $startsAt,
                    'expires_at' => $expiresAt,
                    'trial_ends_at' => $existing->trial_ends_at,
                    'grace_ends_at' => null,
                    'currency' => $currency,
                    'amount_cents' => $amountCents,
                    'payment_reference' => $reference,
                ]);

                return $existing->fresh();
            }

            return Subscription::create([
                'school_id' => $school->id,
                'plan' => $plan,
                'status' => 'active',
                'starts_at' => $startsAt,
                'expires_at' => $expiresAt,
                'currency' => $currency,
                'amount_cents' => $amountCents,
                'payment_reference' => $reference,
            ]);
        });
    }
}

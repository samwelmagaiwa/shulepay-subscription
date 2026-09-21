<?php

namespace App\Http\Middleware;

use App\Models\Subscription;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Restricts route access to schools whose subscription plan meets the minimum.
 *
 * Usage in routes:
 *   ->middleware('plan:pro')          // requires pro or enterprise
 *   ->middleware('plan:enterprise')   // requires enterprise only
 *
 * Intro-offer rule: during the first 30 days after the FIRST activation
 * (starts_at), Basic and Pro schools get access to ALL features regardless
 * of plan — this gives them time to evaluate before committing.
 *
 * Trial subscriptions always get Basic-level access only (no intro offer
 * applies because no payment has been made yet).
 */
class PlanGate
{
    private const PLAN_RANK = ['basic' => 1, 'pro' => 2, 'enterprise' => 3];

    private const INTRO_OFFER_DAYS = 30;

    public function handle(Request $request, Closure $next, string $requiredPlan = 'basic'): Response
    {
        $school = $request->attributes->get('tenant_school')
            ?? $request->attributes->get('active_school');

        if (! $school) {
            return $next($request); // non-tenant context, no gate
        }

        $sub = Subscription::where('school_id', $school->id)->first();

        if (! $sub || $sub->status === 'trial') {
            // Trial access is gated by the plan assigned at provisioning (not always basic)
            $trialPlan = $sub?->plan ?? 'basic';
            if ($this->planRank($requiredPlan) > $this->planRank($trialPlan)) {
                return $this->deny($requiredPlan, $trialPlan);
            }

            return $next($request);
        }

        // Intro offer: first 30 days of paid subscription → full access
        if ($this->inIntroOffer($sub)) {
            return $next($request);
        }

        if ($this->planRank($requiredPlan) > $this->planRank($sub->plan ?? 'basic')) {
            return $this->deny($requiredPlan, $sub->plan ?? 'basic');
        }

        return $next($request);
    }

    private function inIntroOffer(Subscription $sub): bool
    {
        if (! $sub->starts_at) {
            return false;
        }

        // Only applies to Basic and Pro (Enterprise already has everything)
        if (($sub->plan ?? 'basic') === 'enterprise') {
            return false;
        }

        return now()->isBefore($sub->starts_at->copy()->addDays(self::INTRO_OFFER_DAYS));
    }

    private function planRank(string $plan): int
    {
        return self::PLAN_RANK[$plan] ?? 1;
    }

    private function deny(string $required, string $current): Response
    {
        return response()->json([
            'message' => 'Your current plan does not include this feature.',
            'code' => 'PLAN_UPGRADE_REQUIRED',
            'required_plan' => $required,
            'current_plan' => $current,
        ], 403);
    }
}

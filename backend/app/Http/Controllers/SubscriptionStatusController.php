<?php

namespace App\Http\Controllers;

use App\Models\Subscription;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Returns the current tenant's subscription status.
 *
 * Exempt from the subscription block in InitializeTenancy so the frontend
 * can always read status — even when the subscription is expired — to decide
 * which wall or banner to render.
 */
final class SubscriptionStatusController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        $school = $request->attributes->get('tenant_school');

        if (! $school) {
            return response()->json(['message' => 'Not a tenant request.'], 400);
        }

        $sub = Subscription::where('school_id', $school->id)->first();

        if (! $sub) {
            return response()->json([
                'status' => 'none',
                'is_active' => false,
                'code' => 'NO_SUBSCRIPTION',
            ]);
        }

        return response()->json([
            'status' => $sub->status,
            'plan' => $sub->plan,
            'is_active' => $sub->isActive(),
            'days_left' => $sub->daysLeft(),
            'is_expiring_soon' => $sub->isExpiringSoon(7),
            'trial_ends_at' => $sub->trial_ends_at?->toDateString(),
            'expires_at' => $sub->expires_at?->toDateString(),
            'grace_ends_at' => $sub->grace_ends_at?->toDateString(),
        ]);
    }
}

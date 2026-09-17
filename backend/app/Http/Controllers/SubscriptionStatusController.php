<?php

namespace App\Http\Controllers;

use App\Models\Subscription;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Returns the current tenant's subscription status.
 *
 * This endpoint is exempted from the subscription block in InitializeTenancy
 * so the frontend can always read the status — even when the subscription
 * is expired — to decide what wall/banner to show.
 */
final class SubscriptionStatusController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        $school = $request->attributes->get('tenant_school');

        if (! $school) {
            return response()->json(['message' => 'Not a tenant request.'], 400);
        }

        $sub = Subscription::where('school_id', $school->id)
            ->orderByDesc('id')
            ->first();

        if (! $sub) {
            return response()->json([
                'status' => 'none',
                'is_active' => false,
                'code' => 'NO_SUBSCRIPTION',
                'message' => 'No subscription found for this school.',
            ]);
        }

        $now = now();
        $daysLeft = null;

        if ($sub->status === 'trial' && $sub->trial_ends_at) {
            $daysLeft = max(0, (int) $now->diffInDays($sub->trial_ends_at, false));
        } elseif ($sub->status === 'active' && $sub->expires_at) {
            $daysLeft = max(0, (int) $now->diffInDays($sub->expires_at, false));
        }

        return response()->json([
            'status' => $sub->status,
            'plan' => $sub->plan,
            'is_active' => $sub->isActive(),
            'days_left' => $daysLeft,
            'trial_ends_at' => $sub->trial_ends_at?->toDateString(),
            'expires_at' => $sub->expires_at?->toDateString(),
            'grace_ends_at' => $sub->grace_ends_at?->toDateString(),
        ]);
    }
}

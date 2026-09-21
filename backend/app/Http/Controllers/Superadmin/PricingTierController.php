<?php

namespace App\Http\Controllers\Superadmin;

use App\Http\Controllers\Controller;
use App\Models\School;
use App\Models\SubscriptionPricingTier;
use App\Services\SubscriptionPricingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Manages subscription pricing tiers and provides per-school quote calculation.
 *
 * All routes require role:superadmin.
 */
final class PricingTierController extends Controller
{
    public function __construct(private readonly SubscriptionPricingService $pricing) {}

    /**
     * GET /superadmin/pricing-tiers
     * All active tiers, grouped by plan.
     */
    public function index(): JsonResponse
    {
        return response()->json(['data' => $this->pricing->allTiers()]);
    }

    /**
     * GET /api/pricing-tiers/public
     * Public endpoint used by the landing page — no auth required.
     * Returns tiers grouped by plan, sorted by min_students ascending.
     */
    public function public(): JsonResponse
    {
        return response()->json(['data' => $this->pricing->allTiers()]);
    }

    /**
     * POST /superadmin/pricing-tiers
     * Create a new tier.
     */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'plan' => 'required|in:basic,pro,enterprise',
            'min_students' => 'required|integer|min:0',
            'max_students' => 'nullable|integer|min:1|gt:min_students',
            'price_per_student_cents' => 'required|integer|min:1',
            'currency' => 'sometimes|string|size:3',
            'label' => 'nullable|string|max:80',
        ]);

        $data['currency'] ??= 'TZS';
        $data['is_active'] = true;

        // Auto-label if none provided
        if (empty($data['label'])) {
            $max = isset($data['max_students']) ? $data['max_students'] : '+';
            $data['label'] = ucfirst($data['plan']).' '.$data['min_students'].'–'.$max;
        }

        $tier = SubscriptionPricingTier::create($data);

        return response()->json(['data' => $this->pricing->formatTier($tier)], 201);
    }

    /**
     * PUT /superadmin/pricing-tiers/{tier}
     * Update an existing tier.
     */
    public function update(Request $request, SubscriptionPricingTier $pricingTier): JsonResponse
    {
        $data = $request->validate([
            'plan' => 'sometimes|in:basic,pro,enterprise',
            'min_students' => 'sometimes|integer|min:0',
            'max_students' => 'nullable|integer|min:1',
            'price_per_student_cents' => 'sometimes|integer|min:1',
            'currency' => 'sometimes|string|size:3',
            'label' => 'nullable|string|max:80',
            'is_active' => 'sometimes|boolean',
        ]);

        $pricingTier->update($data);

        return response()->json(['data' => $this->pricing->formatTier($pricingTier->fresh())]);
    }

    /**
     * DELETE /superadmin/pricing-tiers/{tier}
     * Soft-deactivate a tier (never hard-delete to preserve history).
     */
    public function destroy(SubscriptionPricingTier $pricingTier): JsonResponse
    {
        $pricingTier->update(['is_active' => false]);

        return response()->json(['message' => 'Tier deactivated.']);
    }

    /**
     * POST /superadmin/schools/{school}/subscription/calculate
     * Calculate the subscription amount for a school given plan + months.
     * Called by the Extend Period modal to auto-fill the amount.
     */
    public function calculate(Request $request, School $school): JsonResponse
    {
        $data = $request->validate([
            'plan' => 'required|in:basic,pro,enterprise',
            'months' => 'required|integer|min:1|max:24',
        ]);

        $result = $this->pricing->calculate($school, $data['plan'], $data['months']);

        // Remove the Eloquent model before returning
        unset($result['tier']);

        return response()->json(['data' => $result]);
    }
}

<?php

namespace App\Http\Controllers\Superadmin;

use App\Actions\ActivateSubscription;
use App\Http\Controllers\Controller;
use App\Models\School;
use App\Models\Subscription;
use App\Services\AuditLogger;
use App\Services\TenancyManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class SubscriptionController extends Controller
{
    /**
     * GET /superadmin/subscriptions
     *
     * All schools with their latest subscription record.
     */
    public function index(): JsonResponse
    {
        $schools = School::with(['subscription'])
            ->orderBy('name')
            ->get()
            ->map(fn (School $s) => $this->format($s));

        return response()->json(['data' => $schools]);
    }

    /**
     * POST /superadmin/schools/{school}/subscription/activate
     *
     * Superadmin manually activates or renews a subscription after
     * confirming receipt of payment.
     */
    public function activate(Request $request, School $school, ActivateSubscription $action): JsonResponse
    {
        $data = $request->validate([
            'months' => 'required|integer|min:1|max:24',
            'amount_cents' => 'required|integer|min:0',
            'reference' => 'required|string|max:100',
            'plan' => 'sometimes|in:basic,pro,enterprise',
            'currency' => 'sometimes|string|size:3',
        ]);

        $subscription = $action->execute(
            school: $school,
            months: $data['months'],
            amountCents: $data['amount_cents'],
            reference: $data['reference'],
            plan: $data['plan'] ?? 'basic',
            currency: $data['currency'] ?? 'TZS',
        );

        AuditLogger::log('subscription.activated', $school, [
            'months' => $data['months'],
            'expires_at' => $subscription->expires_at,
            'reference' => $data['reference'],
            'amount_cents' => $data['amount_cents'],
            'activated_by' => auth()->id(),
        ]);

        return response()->json([
            'message' => "Subscription activated. Expires {$subscription->expires_at->toDateString()}.",
            'data' => $this->format($school->fresh(['subscription'])),
        ], 200);
    }

    /**
     * POST /superadmin/schools/{school}/subscription/suspend
     *
     * Suspend access immediately (e.g. chargeback or policy violation).
     */
    public function suspend(School $school): JsonResponse
    {
        $sub = Subscription::where('school_id', $school->id)->orderByDesc('id')->first();

        if (! $sub) {
            return response()->json(['message' => 'No subscription found.'], 404);
        }

        $sub->update(['status' => 'suspended']);

        AuditLogger::log('subscription.suspended', $school, [
            'suspended_by' => auth()->id(),
        ]);

        return response()->json([
            'message' => 'Subscription suspended.',
            'data' => $this->format($school->fresh(['subscription'])),
        ]);
    }

    /**
     * POST /superadmin/schools/{school}/subscription/unsuspend
     *
     * Restore a suspended subscription to its previous state.
     */
    public function unsuspend(School $school): JsonResponse
    {
        $sub = Subscription::where('school_id', $school->id)->orderByDesc('id')->first();

        if (! $sub) {
            return response()->json(['message' => 'No subscription found.'], 404);
        }

        $now = now();
        $status = match (true) {
            $sub->expires_at && $sub->expires_at->isFuture() => 'active',
            $sub->trial_ends_at && $sub->trial_ends_at->isFuture() && $sub->plan === 'trial' => 'trial',
            default => 'active',
        };

        $sub->update(['status' => $status]);

        return response()->json([
            'message' => 'Subscription restored.',
            'data' => $this->format($school->fresh(['subscription'])),
        ]);
    }

    /**
     * GET /superadmin/schools/{school}/student-count
     *
     * Returns the total number of students in the school's tenant DB.
     * Manually initializes tenancy since superadmin routes bypass middleware.
     */
    public function studentCount(School $school, TenancyManager $tenancy): JsonResponse
    {
        if (! $school->is_provisioned || ! $school->database) {
            return response()->json(['count' => 0]);
        }

        try {
            $tenancy->initialize($school);
            $count = DB::connection('tenant')->table('students')->count();
        } catch (\Throwable) {
            $count = 0;
        } finally {
            $tenancy->end();
        }

        return response()->json(['count' => $count]);
    }

    private function format(School $school): array
    {
        $sub = $school->subscription;

        return [
            'id' => $school->id,
            'name' => $school->name,
            'slug' => $school->slug,
            'is_provisioned' => $school->is_provisioned,
            'subscription' => $sub ? [
                'id' => $sub->id,
                'plan' => $sub->plan,
                'status' => $sub->status,
                'is_active' => $sub->isActive(),
                'trial_ends_at' => $sub->trial_ends_at?->toDateTimeString(),
                'starts_at' => $sub->starts_at?->toDateTimeString(),
                'expires_at' => $sub->expires_at?->toDateTimeString(),
                'grace_ends_at' => $sub->grace_ends_at?->toDateTimeString(),
                'currency' => $sub->currency,
                'amount_cents' => $sub->amount_cents,
                'payment_reference' => $sub->payment_reference,
            ] : null,
        ];
    }
}

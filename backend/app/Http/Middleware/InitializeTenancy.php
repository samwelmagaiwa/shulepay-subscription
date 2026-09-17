<?php

namespace App\Http\Middleware;

use App\Models\School;
use App\Models\Subscription;
use App\Services\TenancyManager;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class InitializeTenancy
{
    public function __construct(private TenancyManager $tenancy) {}

    // Auth routes always pass through without tenancy so superadmin and
    // school users can log in regardless of provisioning state.
    private const AUTH_PASSTHROUGH = [
        'api/auth/*',
        'api/2fa/*',
    ];

    public function handle(Request $request, Closure $next): mixed
    {
        $slug = $this->resolveSlug($request);

        // No subdomain or base domain → superadmin/central access, skip tenancy
        if ($slug === null) {
            return $next($request);
        }

        // Auth endpoints must work from any subdomain — no tenancy required
        if ($request->is(self::AUTH_PASSTHROUGH)) {
            return $next($request);
        }

        $school = School::where('slug', $slug)
            ->where('is_active', true)
            ->where('is_provisioned', true)
            ->first();

        if (! $school) {
            return response()->json([
                'message' => 'School not found or not yet provisioned.',
            ], 404);
        }

        // Make the resolved school available to controllers (e.g. SubscriptionStatusController)
        $request->attributes->set('tenant_school', $school);

        // Subscription guard — skipped for the status endpoint so the frontend
        // can always read subscription state even when the subscription is expired.
        if (! $request->is('api/subscription/status')) {
            $access = $this->checkSubscription($school);
            if ($access !== null) {
                return $access;
            }
        }

        $this->tenancy->initialize($school);

        return $next($request);
    }

    /**
     * Extract the school slug from the subdomain.
     * stmarys.shulepay.nexoryatech.com → "stmarys"
     * shulepay.nexoryatech.com → null (central/superadmin domain)
     */
    private function resolveSlug(Request $request): ?string
    {
        $host = $request->getHost();
        $baseDomain = config('tenancy.central_domain', env('CENTRAL_DOMAIN', 'shulepay.nexoryatech.com'));

        // Exact base domain → no tenant
        if ($host === $baseDomain) {
            return null;
        }

        // Must end with .{baseDomain}
        $suffix = '.'.$baseDomain;
        if (! str_ends_with($host, $suffix)) {
            // Localhost or unknown — check if there is a slug in the host
            // e.g. stmarys.localhost → "stmarys"
            $parts = explode('.', $host);
            if (count($parts) >= 2 && $parts[0] !== 'www') {
                return $parts[0];
            }

            return null;
        }

        $slug = substr($host, 0, -strlen($suffix));

        // Reject www or empty
        if ($slug === '' || $slug === 'www') {
            return null;
        }

        return $slug;
    }

    private function checkSubscription(School $school): ?JsonResponse
    {
        $subscription = Subscription::where('school_id', $school->id)
            ->orderByDesc('id')
            ->first();

        if (! $subscription) {
            return response()->json([
                'message' => 'No active subscription found for this school.',
                'code' => 'NO_SUBSCRIPTION',
            ], 402);
        }

        $now = now();

        if ($subscription->status === 'suspended' || $subscription->status === 'cancelled') {
            return response()->json([
                'message' => 'Your school subscription has been suspended. Please contact support.',
                'code' => 'SUSPENDED',
            ], 402);
        }

        // Grace period: allow access but warn
        if ($subscription->status === 'grace' && $subscription->grace_ends_at && $now->isAfter($subscription->grace_ends_at)) {
            return response()->json([
                'message' => 'Your grace period has ended. Please renew your subscription.',
                'code' => 'GRACE_EXPIRED',
            ], 402);
        }

        // Expired but no grace set
        if ($subscription->status === 'active' && $subscription->expires_at && $now->isAfter($subscription->expires_at)) {
            return response()->json([
                'message' => 'Your subscription has expired. Please renew to continue.',
                'code' => 'EXPIRED',
                'expired_at' => $subscription->expires_at,
            ], 402);
        }

        // Trial expired
        if ($subscription->status === 'trial' && $subscription->trial_ends_at && $now->isAfter($subscription->trial_ends_at)) {
            return response()->json([
                'message' => 'Your trial has ended. Please subscribe to continue.',
                'code' => 'TRIAL_EXPIRED',
                'trial_ended_at' => $subscription->trial_ends_at,
            ], 402);
        }

        return null;
    }
}

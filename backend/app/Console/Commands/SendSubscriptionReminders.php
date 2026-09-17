<?php

namespace App\Console\Commands;

use App\Models\School;
use App\Models\Subscription;
use App\Services\Sms\SmsService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class SendSubscriptionReminders extends Command
{
    protected $signature = 'subscription:reminders';

    protected $description = 'Send SMS reminders to schools whose subscriptions are expiring soon';

    public function handle(SmsService $sms): int
    {
        $now = now();
        $thresholds = [7, 3, 1]; // days before expiry

        foreach ($thresholds as $days) {
            $windowStart = $now->copy()->addDays($days)->startOfDay();
            $windowEnd = $now->copy()->addDays($days)->endOfDay();

            // Trial expiries
            $trialExpiring = Subscription::on('mysql')
                ->where('status', 'trial')
                ->whereBetween('trial_ends_at', [$windowStart, $windowEnd])
                ->with('school')
                ->get();

            foreach ($trialExpiring as $sub) {
                $this->sendReminder($sms, $sub, $days, 'trial');
            }

            // Active subscription expiries
            $activeExpiring = Subscription::on('mysql')
                ->where('status', 'active')
                ->whereBetween('expires_at', [$windowStart, $windowEnd])
                ->with('school')
                ->get();

            foreach ($activeExpiring as $sub) {
                $this->sendReminder($sms, $sub, $days, 'active');
            }
        }

        // Also notify schools that expired today (move to grace or suspended)
        $expiredToday = Subscription::on('mysql')
            ->where('status', 'trial')
            ->where('trial_ends_at', '<', $now)
            ->with('school')
            ->get();

        foreach ($expiredToday as $sub) {
            $this->notifyExpired($sms, $sub);
        }

        return Command::SUCCESS;
    }

    private function sendReminder(SmsService $sms, Subscription $sub, int $days, string $type): void
    {
        $school = $sub->school;
        if (! $school) {
            return;
        }

        $phone = $this->resolvePhone($school);
        if (! $phone) {
            Log::info("[SubscriptionReminder] No phone for school {$school->id} ({$school->name})");

            return;
        }

        $endDate = $type === 'trial'
            ? $sub->trial_ends_at->format('d M Y')
            : $sub->expires_at->format('d M Y');

        $dayWord = $days === 1 ? 'siku 1 imebaki' : "siku {$days} zimebaki";
        $typeLabel = $type === 'trial' ? 'Trial' : 'Subscription';

        $message = "{$typeLabel} ya {$school->name} kwenye ShulePay inaisha tarehe {$endDate} ({$dayWord}). "
            .'Wasiliana nasi kulipa na kuendelea. Simu: 0700-000-000';

        $sent = $sms->send($phone, $message);

        Log::info("[SubscriptionReminder] {$days}-day reminder ".($sent ? 'sent' : 'FAILED')." → {$school->name} ({$phone})");
    }

    private function notifyExpired(SmsService $sms, Subscription $sub): void
    {
        $school = $sub->school;
        if (! $school) {
            return;
        }

        $phone = $this->resolvePhone($school);
        if (! $phone) {
            return;
        }

        $message = "ShulePay: Trial ya {$school->name} imekwisha. "
            .'Akaunti imefungwa kwa sasa. Lipa sasa ili kuendelea. Simu: 0700-000-000';

        $sms->send($phone, $message);
    }

    private function resolvePhone(School $school): ?string
    {
        // Try to find the owner/admin user for this school from the tenant DB
        try {
            $tenantDb = $school->database;
            if (! $tenantDb) {
                return null;
            }

            $user = DB::connection('tenant')
                ->table('users')
                ->where('school_id', $school->id)
                ->whereNotNull('phone')
                ->orderBy('id')
                ->first();

            return $user?->phone ?? null;
        } catch (\Throwable $e) {
            Log::warning("[SubscriptionReminder] Could not fetch phone for school {$school->id}: ".$e->getMessage());

            return null;
        }
    }
}

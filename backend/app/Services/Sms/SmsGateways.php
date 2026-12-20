<?php

namespace App\Services\Sms;

use App\Models\School;
use App\Models\SchoolSmsSetting;

/**
 * Decides which account an SMS leaves from.
 *
 *  - no settings row, or mode "platform": the platform's shared account (config / .env)
 *  - mode "custom": the school's own provider account and sender ID. If that account is
 *    incomplete or fails, the message fails. It never silently borrows the platform's
 *    sender name and credits.
 *  - mode "disabled": nothing is sent.
 */
final class SmsGateways
{
    public static function platform(): SmsGatewayInterface
    {
        return match (config('sms.driver')) {
            'beem' => new BeemGateway,
            default => new KilakonaGateway,
        };
    }

    public static function forSchool(?School $school): SmsGatewayInterface
    {
        $setting = $school ? SchoolSmsSetting::where('school_id', $school->id)->first() : null;

        return match ($setting?->mode) {
            SchoolSmsSetting::MODE_DISABLED => new BlockedGateway('SMS is switched off for this school.'),
            SchoolSmsSetting::MODE_CUSTOM => self::custom($setting),
            default => self::platform(),
        };
    }

    /** The school's own account. Used for sending and, directly, by the superadmin's test button. */
    public static function custom(SchoolSmsSetting $setting): SmsGatewayInterface
    {
        if (! $setting->hasKeys() || ! in_array($setting->provider, SchoolSmsSetting::PROVIDERS, true) || blank($setting->sender_id)) {
            return new BlockedGateway('This school\'s own SMS account is incomplete.');
        }

        $credentials = SmsCredentials::fromSetting($setting);

        return $setting->provider === 'beem' ? new BeemGateway($credentials) : new KilakonaGateway($credentials);
    }
}

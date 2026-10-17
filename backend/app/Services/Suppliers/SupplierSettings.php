<?php

namespace App\Services\Suppliers;

use App\Support\Tenant;

/**
 * The school's own purchasing rules, kept in School::settings['suppliers'].
 *
 * Owner approval of every bill is a fixed rule of the module, not a setting; what a school
 * can tune is the amount an accountant may pay without the owner's approval, and the tax rates.
 */
final class SupplierSettings
{
    public const DEFAULTS = [
        // Payments up to this need no owner approval when an accountant records them (TZS 500,000).
        'payment_approval_limit_cents' => 50_000_000,
        'vat_rate' => 18.0,
        'wht_goods_rate' => 2.0,
        'wht_services_rate' => 5.0,
        // WHT only applies from this payment size upward (TZS 1,000,000).
        'wht_threshold_cents' => 100_000_000,
    ];

    public static function all(): array
    {
        $stored = Tenant::school()?->settings['suppliers'] ?? [];

        return array_merge(self::DEFAULTS, array_intersect_key($stored, self::DEFAULTS));
    }

    public static function get(string $key): mixed
    {
        return self::all()[$key] ?? null;
    }

    public static function save(array $values): array
    {
        $school = Tenant::school();
        $settings = $school->settings ?? [];
        $settings['suppliers'] = array_merge(self::all(), array_intersect_key($values, self::DEFAULTS));
        $school->update(['settings' => $settings]);

        return self::all();
    }
}

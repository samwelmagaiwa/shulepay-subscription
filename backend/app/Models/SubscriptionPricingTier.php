<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class SubscriptionPricingTier extends Model
{
    protected $connection = 'mysql';

    protected $fillable = [
        'plan', 'min_students', 'max_students',
        'price_per_student_cents', 'currency', 'label', 'is_active',
    ];

    protected $casts = [
        'min_students' => 'integer',
        'max_students' => 'integer',
        'price_per_student_cents' => 'integer',
        'is_active' => 'boolean',
    ];

    public function scopeActive(Builder $q): void
    {
        $q->where('is_active', true);
    }

    public function scopeForPlan(Builder $q, string $plan): void
    {
        $q->where('plan', $plan);
    }

    /** Find the tier that covers $studentCount for the given plan. */
    public static function resolve(string $plan, int $studentCount): ?self
    {
        return static::active()
            ->forPlan($plan)
            ->where('min_students', '<=', $studentCount)
            ->where(function (Builder $q) use ($studentCount) {
                $q->whereNull('max_students')
                    ->orWhere('max_students', '>=', $studentCount);
            })
            ->orderByDesc('min_students') // most specific tier wins
            ->first();
    }
}

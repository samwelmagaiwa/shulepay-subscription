<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Subscription extends Model
{
    // Always reads from the central DB — never the tenant DB
    protected $connection = 'mysql';

    protected $fillable = [
        'school_id', 'plan', 'status',
        'trial_ends_at', 'starts_at', 'expires_at', 'grace_ends_at',
        'currency', 'amount_cents', 'payment_reference', 'meta',
    ];

    protected $casts = [
        'trial_ends_at' => 'datetime',
        'starts_at'     => 'datetime',
        'expires_at'    => 'datetime',
        'grace_ends_at' => 'datetime',
        'meta'          => 'array',
    ];

    public function school(): BelongsTo
    {
        return $this->belongsTo(School::class);
    }

    public function isActive(): bool
    {
        $now = now();

        return match ($this->status) {
            'trial'  => ! $this->trial_ends_at || $now->isBefore($this->trial_ends_at),
            'active' => ! $this->expires_at || $now->isBefore($this->expires_at),
            'grace'  => $this->grace_ends_at && $now->isBefore($this->grace_ends_at),
            default  => false,
        };
    }
}

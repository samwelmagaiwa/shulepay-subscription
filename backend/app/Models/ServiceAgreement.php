<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A school's signed service agreement. Lives in the central database whichever school is active.
 *
 * The signature is an HMAC over the document hash, the signer, the time and the reference, keyed
 * with the application key, so a changed document or a forged row can be detected later.
 */
class ServiceAgreement extends Model
{
    public const SUBMITTED = 'submitted';

    public const ACCEPTED = 'accepted';

    public const ACTIVE = 'active';

    public const REJECTED = 'rejected';

    protected $connection = 'mysql';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'signed_at' => 'datetime',
            'reviewed_at' => 'datetime',
            'activated_at' => 'datetime',
        ];
    }

    public function school(): BelongsTo
    {
        return $this->belongsTo(School::class);
    }

    /** Canonical form of the document, so the same content always hashes the same. */
    public static function hashContent(array $content): string
    {
        return hash('sha256', json_encode($content, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    public static function sign(string $contentHash, int $userId, string $signedAtIso, string $reference): string
    {
        return hash_hmac('sha256', implode('|', [$contentHash, $userId, $signedAtIso, $reference]), (string) config('app.key'));
    }

    public function contentDocument(): array
    {
        return json_decode($this->content, true) ?: [];
    }

    /** @return array{content: bool, signature: bool} whether the stored proof still matches the stored document */
    public function integrity(): array
    {
        $contentOk = hash_equals($this->content_hash, self::hashContent($this->contentDocument()));
        $signatureOk = hash_equals(
            $this->signature_hash,
            self::sign($this->content_hash, (int) $this->signed_by, $this->signed_at->toIso8601String(), (string) $this->reference),
        );

        return ['content' => $contentOk, 'signature' => $signatureOk];
    }

    /** Whether this school has an agreement the platform has accepted (so activation may proceed). */
    public static function coversActivation(School $school): bool
    {
        return static::where('school_id', $school->id)->whereIn('status', [self::ACCEPTED, self::ACTIVE])->exists();
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/** A phone running the mobile app, signed in as one user. */
class AppDevice extends Model
{
    /** A device that has not been seen for this many days must sign in again. */
    public const TOKEN_DAYS = 30;

    protected $fillable = [
        'user_id', 'platform', 'push_token', 'device_name', 'app_version',
        'resume_token_hash', 'password_fingerprint', 'last_seen_at', 'revoked_at',
    ];

    protected $hidden = ['resume_token_hash', 'password_fingerprint'];

    protected function casts(): array
    {
        return ['last_seen_at' => 'datetime', 'revoked_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Not revoked and seen within the last TOKEN_DAYS days. */
    public function scopeActive(Builder $query): Builder
    {
        return $query->whereNull('revoked_at')->where('last_seen_at', '>=', now()->subDays(self::TOKEN_DAYS));
    }

    /** Replaces the resume token and returns the new plain value (only its hash is stored). */
    public function issueResumeToken(): string
    {
        $plain = Str::random(64);
        $this->resume_token_hash = hash('sha256', $plain);

        return $plain;
    }

    /** Signs the phone out for good: the next resume is refused and no push goes to it. */
    public function revoke(): void
    {
        $this->forceFill(['revoked_at' => now(), 'push_token' => null, 'resume_token_hash' => null])->save();
    }

    public function matchesToken(string $plain): bool
    {
        return $this->resume_token_hash !== null && hash_equals($this->resume_token_hash, hash('sha256', $plain));
    }
}

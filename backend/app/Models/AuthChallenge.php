<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Short-lived second-step login credential (#26). It is not an access
 * token: only the SHA-256 hash of the raw token is stored and it can be
 * exchanged for a session exclusively through POST /api/auth/2fa/verify.
 */
class AuthChallenge extends Model
{
    use HasUuids;

    public const UPDATED_AT = null;

    public const PURPOSE_TWO_FACTOR_LOGIN = 'two_factor_login';

    /** Must match the auth_challenges_attempts_check constraint. */
    public const MAX_ATTEMPTS = 5;

    protected $keyType = 'string';

    public $incrementing = false;

    protected $guarded = ['*'];

    protected $hidden = ['token_hash'];

    protected function casts(): array
    {
        return [
            'user_id' => 'integer',
            'auth_version' => 'integer',
            'attempts' => 'integer',
            'created_at' => 'immutable_datetime',
            'expires_at' => 'immutable_datetime',
            'consumed_at' => 'immutable_datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isExpired(): bool
    {
        return $this->expires_at->lessThanOrEqualTo(now());
    }
}

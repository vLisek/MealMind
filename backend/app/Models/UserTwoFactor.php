<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * TOTP configuration of a user (#26).
 *
 * The secret is encrypted at rest with APP_KEY and hidden from
 * serialization. A row is either a pending setup (setup_expires_at set)
 * or a confirmed second factor (confirmed_at set), never both.
 */
class UserTwoFactor extends Model
{
    protected $primaryKey = 'user_id';

    public $incrementing = false;

    protected $guarded = ['*'];

    protected $hidden = ['secret'];

    protected function casts(): array
    {
        return [
            'user_id' => 'integer',
            'secret' => 'encrypted',
            'setup_expires_at' => 'immutable_datetime',
            'confirmed_at' => 'immutable_datetime',
            'last_used_step' => 'integer',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isConfirmed(): bool
    {
        return $this->confirmed_at !== null;
    }

    public function isPendingSetupExpired(): bool
    {
        return $this->confirmed_at === null
            && $this->setup_expires_at !== null
            && $this->setup_expires_at->lessThanOrEqualTo(now());
    }
}

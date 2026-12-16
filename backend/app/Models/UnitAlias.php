<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/*
 * `unit_id` is not mass-assignable; assign via `$unit->aliases()->create(...)` or explicitly.
 */
#[Fillable([
    'alias',
    'normalized_alias',
    'locale',
])]
class UnitAlias extends Model
{
    use HasFactory;

    /**
     * @return BelongsTo<Unit, $this>
     */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }
}

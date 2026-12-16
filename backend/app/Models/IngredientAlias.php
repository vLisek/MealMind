<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/*
 * `ingredient_id` is not mass-assignable; assign via `$ingredient->aliases()->create(...)` or explicitly.
 */
#[Fillable([
    'name',
    'normalized_name',
    'locale',
])]
class IngredientAlias extends Model
{
    use HasFactory;

    /**
     * @return BelongsTo<Ingredient, $this>
     */
    public function ingredient(): BelongsTo
    {
        return $this->belongsTo(Ingredient::class);
    }
}

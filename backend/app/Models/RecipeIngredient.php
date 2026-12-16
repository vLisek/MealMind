<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/*
 * `recipe_id` is excluded from mass assignment; assign via `$recipe->ingredients()->create(...)` or explicitly.
 */
#[Fillable([
    'ingredient_id',
    'unit_id',
    'quantity',
    'normalized_quantity',
    'normalized_unit_id',
    'source_ingredient_name',
    'source_quantity_text',
    'notes',
    'position',
])]
class RecipeIngredient extends Model
{
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:6',
            'normalized_quantity' => 'decimal:6',
            'position' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Recipe, $this>
     */
    public function recipe(): BelongsTo
    {
        return $this->belongsTo(Recipe::class);
    }

    /**
     * @return BelongsTo<Ingredient, $this>
     */
    public function ingredient(): BelongsTo
    {
        return $this->belongsTo(Ingredient::class);
    }

    /**
     * @return BelongsTo<Unit, $this>
     */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class, 'unit_id');
    }

    /**
     * @return BelongsTo<Unit, $this>
     */
    public function normalizedUnit(): BelongsTo
    {
        return $this->belongsTo(Unit::class, 'normalized_unit_id');
    }
}

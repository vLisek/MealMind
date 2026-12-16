<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/*
 * `ingredient_id`, `source`, and `external_id` are excluded from mass assignment
 * to protect catalog provenance and external identity integrity.
 */
#[Fillable([
    'source_name',
    'source_version',
    'source_updated_at',
    'imported_at',
])]
class IngredientSource extends Model
{
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'source_updated_at' => 'datetime',
            'imported_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Ingredient, $this>
     */
    public function ingredient(): BelongsTo
    {
        return $this->belongsTo(Ingredient::class);
    }

    /**
     * @return HasOne<IngredientNutrition, $this>
     */
    public function nutrition(): HasOne
    {
        return $this->hasOne(IngredientNutrition::class, 'ingredient_source_id');
    }
}

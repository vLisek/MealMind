<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/*
 * `ingredient_id`, `source`, and `ingredient_source_id` are excluded from mass assignment;
 * set them explicitly or through trusted relations/services.
 */
#[Fillable([
    'energy_kcal',
    'protein_g',
    'carbohydrates_g',
    'fat_g',
])]
class IngredientNutrition extends Model
{
    use HasFactory;

    protected $table = 'ingredient_nutrition';

    protected $primaryKey = 'ingredient_id';

    public $incrementing = false;

    protected $keyType = 'int';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'energy_kcal' => 'decimal:4',
            'protein_g' => 'decimal:4',
            'carbohydrates_g' => 'decimal:4',
            'fat_g' => 'decimal:4',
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
     * @return BelongsTo<IngredientSource, $this>
     */
    public function ingredientSource(): BelongsTo
    {
        return $this->belongsTo(IngredientSource::class);
    }
}

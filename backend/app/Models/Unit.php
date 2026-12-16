<?php

namespace App\Models;

use App\Enums\UnitDimension;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'code',
    'name',
    'symbol',
    'dimension',
    'conversion_factor',
    'is_base',
    'is_active',
])]
class Unit extends Model
{
    use HasFactory;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'is_base' => false,
        'is_active' => true,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'dimension' => UnitDimension::class,
            'conversion_factor' => 'decimal:9',
            'is_base' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return HasMany<UnitAlias, $this>
     */
    public function aliases(): HasMany
    {
        return $this->hasMany(UnitAlias::class);
    }

    /**
     * @return HasMany<IngredientUnitConversion, $this>
     */
    public function ingredientUnitConversions(): HasMany
    {
        return $this->hasMany(IngredientUnitConversion::class);
    }

    /**
     * @return HasMany<RecipeIngredient, $this>
     */
    public function recipeIngredients(): HasMany
    {
        return $this->hasMany(RecipeIngredient::class, 'unit_id');
    }

    /**
     * @return HasMany<RecipeIngredient, $this>
     */
    public function normalizedRecipeIngredients(): HasMany
    {
        return $this->hasMany(RecipeIngredient::class, 'normalized_unit_id');
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable([
    'name',
    'normalized_name',
    'description',
    'density_g_per_ml',
    'is_active',
])]
class Ingredient extends Model
{
    use HasFactory;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'is_active' => true,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'density_g_per_ml' => 'decimal:6',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return HasMany<IngredientAlias, $this>
     */
    public function aliases(): HasMany
    {
        return $this->hasMany(IngredientAlias::class);
    }

    /**
     * @return HasMany<IngredientSource, $this>
     */
    public function sources(): HasMany
    {
        return $this->hasMany(IngredientSource::class);
    }

    /**
     * @return HasOne<IngredientNutrition, $this>
     */
    public function nutrition(): HasOne
    {
        return $this->hasOne(IngredientNutrition::class);
    }

    /**
     * @return HasMany<IngredientUnitConversion, $this>
     */
    public function unitConversions(): HasMany
    {
        return $this->hasMany(IngredientUnitConversion::class);
    }

    /**
     * @return HasMany<RecipeIngredient, $this>
     */
    public function recipeIngredients(): HasMany
    {
        return $this->hasMany(RecipeIngredient::class);
    }

    /**
     * @return HasMany<IngredientDietaryProperty, $this>
     */
    public function dietaryProperties(): HasMany
    {
        return $this->hasMany(IngredientDietaryProperty::class);
    }
}

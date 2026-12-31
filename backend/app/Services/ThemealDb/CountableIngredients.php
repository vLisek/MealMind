<?php

namespace App\Services\ThemealDb;

use App\Models\IngredientUnitConversion;
use App\Services\Ingredients\IngredientNameNormalizer;

/**
 * Whether a bare number ("2") may be read as that many pieces (#52). True only
 * for names that are clearly counted, or for a catalog product that already has
 * a `piece` conversion. Otherwise "1" of salt would become one piece of salt.
 */
class CountableIngredients
{
    private const NAMES = [
        'egg', 'eggs', 'free-range egg', 'free-range eggs', 'egg yolk', 'egg yolks', 'egg white', 'egg whites',
        'onion', 'onions', 'red onion', 'red onions', 'shallot', 'shallots', 'garlic clove', 'garlic cloves',
        'carrot', 'carrots', 'potato', 'potatoes', 'tomato', 'tomatoes', 'lemon', 'lemons', 'lime', 'limes',
        'apple', 'apples', 'banana', 'bananas', 'avocado', 'avocados', 'bay leaf', 'bay leaves',
        'chicken breast', 'chicken breasts', 'chicken thighs',
    ];

    public function __construct(
        private readonly IngredientNameNormalizer $normalizer,
    ) {}

    public function includes(string $name, ?int $ingredientId): bool
    {
        if (in_array($this->normalizer->normalize($name), self::NAMES, true)) {
            return true;
        }

        return $ingredientId !== null && IngredientUnitConversion::query()
            ->where('ingredient_id', $ingredientId)
            ->whereHas('unit', fn ($unit) => $unit->where('code', 'piece'))
            ->exists();
    }
}

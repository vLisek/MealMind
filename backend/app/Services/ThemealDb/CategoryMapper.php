<?php

namespace App\Services\ThemealDb;

/**
 * TheMealDB categories mapped to the MealMind dictionary, and separately to the
 * role a recipe could play in the future meal planner (#52). Any other category,
 * also a new one of the source, is a main dish; no category maps to nothing.
 */
final class CategoryMapper
{
    public const MEAL_BREAKFAST = 'breakfast';

    public const MEAL_SNACK = 'snack';

    public const MEAL_MAIN = 'main';

    /**
     * TheMealDB category (lowercase) => [category slug, planner role].
     *
     * @var array<string, array{0: string, 1: string}>
     */
    private const CATEGORIES = [
        'breakfast' => ['sniadania', self::MEAL_BREAKFAST],
        'dessert' => ['desery', self::MEAL_SNACK],
        'starter' => ['przekaski', self::MEAL_SNACK],
        'side' => ['przekaski', self::MEAL_SNACK],
        'beef' => ['obiady', self::MEAL_MAIN],
        'chicken' => ['obiady', self::MEAL_MAIN],
        'goat' => ['obiady', self::MEAL_MAIN],
        'lamb' => ['obiady', self::MEAL_MAIN],
        'miscellaneous' => ['obiady', self::MEAL_MAIN],
        'pasta' => ['obiady', self::MEAL_MAIN],
        'pork' => ['obiady', self::MEAL_MAIN],
        'seafood' => ['obiady', self::MEAL_MAIN],
        'vegan' => ['obiady', self::MEAL_MAIN],
        'vegetarian' => ['obiady', self::MEAL_MAIN],
    ];

    public static function categorySlug(?string $category): ?string
    {
        return self::map($category)[0] ?? null;
    }

    public static function mealRole(?string $category): ?string
    {
        return self::map($category)[1] ?? null;
    }

    /**
     * @return array{0: string, 1: string}|null
     */
    private static function map(?string $category): ?array
    {
        if ($category === null || $category === '') {
            return null;
        }

        return self::CATEGORIES[mb_strtolower($category)] ?? ['obiady', self::MEAL_MAIN];
    }
}

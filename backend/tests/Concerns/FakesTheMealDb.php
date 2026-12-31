<?php

namespace Tests\Concerns;

/**
 * Controlled TheMealDB records; tests never reach the real service.
 */
trait FakesTheMealDb
{
    /**
     * @param  array<string, mixed>  $overrides
     * @param  list<array{0: string, 1: ?string}>|null  $ingredients
     * @return array<string, mixed>
     */
    protected function meal(array $overrides = [], ?array $ingredients = null): array
    {
        $ingredients ??= [['Salt', '1 tsp'], ['Eggs', '2'], ['Flour', '150g']];

        $meal = [
            'idMeal' => '52772',
            'strMeal' => 'Teriyaki Test',
            'strCategory' => 'Chicken',
            'strArea' => 'Japanese',
            'strInstructions' => "step 1\r\nMix everything.\r\n\r\nstep 2\r\nBake.",
            'strMealThumb' => 'https://www.themealdb.com/images/media/meals/test123.jpg',
            'strTags' => 'Meat,Casserole',
            'strSource' => 'https://example.com/recipe',
            'strYoutube' => '',
            'strCreativeCommonsConfirmed' => null,
        ];

        for ($slot = 1; $slot <= 20; $slot++) {
            [$name, $measure] = $ingredients[$slot - 1] ?? ['', ''];
            $meal["strIngredient{$slot}"] = $name;
            $meal["strMeasure{$slot}"] = $measure;
        }

        return array_merge($meal, $overrides);
    }
}

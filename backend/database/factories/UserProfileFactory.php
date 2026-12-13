<?php

namespace Database\Factories;

use App\Enums\DietType;
use App\Enums\NutritionGoal;
use App\Models\User;
use App\Models\UserProfile;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<UserProfile>
 */
class UserProfileFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'diet_type' => fake()->randomElement(DietType::values()),
            'allergies' => fake()->randomElements(['peanuts', 'tree_nuts', 'gluten', 'milk', 'eggs', 'soy'], fake()->numberBetween(0, 2)),
            'intolerances' => fake()->randomElements(['lactose', 'fructose', 'gluten', 'sorbitol'], fake()->numberBetween(0, 1)),
            'food_preferences' => fake()->randomElements(['spicy', 'sweet', 'quick', 'high_protein', 'low_sugar', 'budget_friendly'], fake()->numberBetween(0, 2)),
            'food_restrictions' => fake()->randomElements(['pork', 'beef', 'alcohol', 'added_sugar', 'processed_food'], fake()->numberBetween(0, 2)),
            'nutrition_goal' => fake()->randomElement(NutritionGoal::values()),
            'daily_calorie_target' => fake()->numberBetween(1500, 3000),
            'protein_target_g' => fake()->randomFloat(2, 50, 200),
            'carbohydrate_target_g' => fake()->randomFloat(2, 100, 400),
            'fat_target_g' => fake()->randomFloat(2, 30, 120),
        ];
    }

    /**
     * Indicate an empty profile (defaults only), as created by the data migration.
     */
    public function empty(): static
    {
        return $this->state(fn (array $attributes) => [
            'diet_type' => null,
            'allergies' => [],
            'intolerances' => [],
            'food_preferences' => [],
            'food_restrictions' => [],
            'nutrition_goal' => null,
            'daily_calorie_target' => null,
            'protein_target_g' => null,
            'carbohydrate_target_g' => null,
            'fat_target_g' => null,
        ]);
    }
}

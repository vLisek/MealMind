<?php

namespace Database\Factories;

use App\Enums\RecipeOwnerType;
use App\Enums\RecipeSource;
use App\Enums\RecipeVisibility;
use App\Models\Recipe;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Recipe>
 */
class RecipeFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'owner_type' => RecipeOwnerType::User,
            'title' => ucfirst(fake()->words(3, true)),
            'description' => fake()->optional()->paragraph(),
            'preparation_time_minutes' => fake()->numberBetween(5, 90),
            'servings' => fake()->numberBetween(1, 6),
            'category_id' => null,
            'visibility' => RecipeVisibility::Private,
            'source' => RecipeSource::Manual,
            'external_id' => null,
            'source_recipe_id' => null,
            'source_metadata' => null,
        ];
    }

    public function private(): static
    {
        return $this->state(fn (): array => [
            'visibility' => RecipeVisibility::Private,
        ]);
    }

    public function public(): static
    {
        return $this->state(fn (): array => [
            'visibility' => RecipeVisibility::Public,
        ]);
    }

    public function system(): static
    {
        return $this->state(fn (): array => [
            'user_id' => null,
            'owner_type' => RecipeOwnerType::System,
            'visibility' => RecipeVisibility::Public,
            'source_recipe_id' => null,
        ]);
    }

    public function imported(?string $externalId = null, ?Recipe $sourceRecipe = null): static
    {
        return $this->state(fn (): array => [
            'source' => RecipeSource::TheMealDb,
            'external_id' => $externalId
                ?? $sourceRecipe?->external_id
                ?? (string) fake()->unique()->numberBetween(10000, 999999),
            'source_recipe_id' => $sourceRecipe?->id,
            'source_metadata' => [
                'provider' => RecipeSource::TheMealDb->value,
                'imported' => true,
            ],
        ]);
    }

    public function incomplete(): static
    {
        return $this->state(fn (): array => [
            'description' => null,
            'preparation_time_minutes' => null,
            'servings' => null,
            'category_id' => null,
        ]);
    }
}

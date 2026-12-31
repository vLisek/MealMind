<?php

namespace Tests\Feature;

use App\Models\DietaryProperty;
use App\Services\ThemealDb\MealData;
use App\Services\ThemealDb\RecipeImporter;
use Database\Seeders\RecipeCategorySeeder;
use Database\Seeders\UnitSeeder;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\FakesTheMealDb;
use Tests\Concerns\InteractsWithRecipeApi;
use Tests\TestCase;

/**
 * The compatibility endpoint opens a repeatable-read transaction, so it cannot
 * run inside the transaction of RefreshDatabase.
 */
class ThemealDbCompatibilityTest extends TestCase
{
    use DatabaseTruncation;
    use FakesTheMealDb;
    use InteractsWithRecipeApi;

    protected function setUp(): void
    {
        parent::setUp();

        $this->assertSame('mealmind_test', DB::selectOne('SELECT current_database() AS name')->name);
        $this->seed([UnitSeeder::class, RecipeCategorySeeder::class]);
    }

    protected function tearDown(): void
    {
        $this->truncateDatabaseTables();

        parent::tearDown();
    }

    public function test_unclassified_ingredients_of_an_imported_recipe_are_not_reported_as_safe(): void
    {
        $recipe = app(RecipeImporter::class)->import(MealData::fromArray($this->meal()))['recipe'];

        $allergen = DietaryProperty::factory()->allergen()->create();
        $user = $this->createApiUser();
        $user->profile()->updateOrCreate([], ['allergies' => [$allergen->code]]);

        $response = $this->withHeaders($this->bearerHeaders($user))
            ->getJson("/api/recipes/{$recipe->id}/compatibility")
            ->assertOk();

        $response->assertJsonPath('data.status', 'unknown');
    }
}

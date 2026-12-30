<?php

namespace Tests\Feature;

use App\Models\Ingredient;
use App\Models\IngredientUnitConversion;
use App\Models\Recipe;
use App\Models\RecipeIngredient;
use App\Models\Unit;
use App\Services\Recipes\RecipeNutritionCalculator;
use Database\Seeders\UnitSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithRecipeApi;
use Tests\TestCase;

class RecipeNutritionTest extends TestCase
{
    use InteractsWithRecipeApi, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(UnitSeeder::class);
    }

    public function test_returns_all_portion_sizes_and_rounds_only_at_serialization(): void
    {
        $owner = $this->createApiUser();
        $recipe = Recipe::factory()->for($owner)->create(['servings' => 3]);
        $product = Ingredient::factory()->withNutrition([
            'energy_kcal' => '0.0025',
            'protein_g' => '0',
        ])->create();
        $row = $this->addIngredient($recipe, $product, 'g', '1');
        $this->addIngredient($recipe, $product, 'g', '1');
        $this->addIngredient($recipe, $product, 'g', '1');

        $nutrition = app(RecipeNutritionCalculator::class)->calculate($recipe->id, 6);
        $this->assertTrue($nutrition->total->nutrients['energy_kcal']['value']->isEqualTo('0.000075'));

        $headers = $this->bearerHeaders($owner);
        $url = "/api/recipes/{$recipe->id}/nutrition";
        $this->getJson($url, $headers)
            ->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonPath('data.base_servings', 3)
            ->assertJsonPath('data.target_servings', 3)
            ->assertJsonPath('data.status', 'complete')
            ->assertJsonPath('data.total.energy_kcal.value', '0.0001')
            ->assertJsonPath('data.per_serving.energy_kcal.value', '0.0000')
            ->assertJsonPath('data.for_target_servings.energy_kcal.value', '0.0001')
            ->assertJsonPath('data.total.protein_g', ['value' => '0.0000', 'status' => 'complete'])
            ->assertJsonPath('data.issues', []);
        $this->getJson($url.'?servings=6', $headers)
            ->assertOk()
            ->assertJsonPath('data.target_servings', 6)
            ->assertJsonPath('data.for_target_servings.energy_kcal.value', '0.0002');

        $this->assertSame('1.000000', $row->fresh()->quantity);
        $this->assertSame(3, $recipe->fresh()->servings);
    }

    public function test_reports_per_nutrient_and_ingredient_reasons(): void
    {
        $owner = $this->createApiUser();
        $recipe = Recipe::factory()->for($owner)->create(['servings' => 2]);
        $product = Ingredient::factory()->inactive()->withNutrition([
            'protein_g' => '0',
            'carbohydrates_g' => null,
        ])->create();
        $known = $this->addIngredient($recipe, $product, 'g', '100');
        $missingDensity = $this->addIngredient($recipe, $product, 'ml', '100');
        $missingConversion = $this->addIngredient($recipe, $product, 'clove', '2');
        $missingNutrition = $this->addIngredient($recipe, Ingredient::factory()->create(), 'g', '100');
        $descriptive = RecipeIngredient::factory()->for($recipe)->unparsed()->create();

        $response = $this->getJson("/api/recipes/{$recipe->id}/nutrition", $this->bearerHeaders($owner))
            ->assertOk()
            ->assertJsonPath('data.status', 'partial')
            ->assertJsonPath('data.total.status', 'partial')
            ->assertJsonPath('data.total.energy_kcal', ['value' => '150.0000', 'status' => 'partial'])
            ->assertJsonPath('data.total.protein_g', ['value' => '0.0000', 'status' => 'partial'])
            ->assertJsonPath('data.total.carbohydrates_g', ['value' => null, 'status' => 'unavailable']);

        $issues = collect($response->json('data.issues'));
        foreach ([
            'missing_density' => $missingDensity,
            'missing_unit_conversion' => $missingConversion,
            'missing_nutrition' => $missingNutrition,
            'missing_ingredient' => $descriptive,
        ] as $code => $row) {
            $this->assertSame($row->id, $issues->firstWhere('code', $code)['recipe_ingredient_id']);
        }

        $this->assertContains([
            'code' => 'missing_nutrient',
            'recipe_ingredient_id' => $known->id,
            'nutrients' => ['carbohydrates_g'],
            'scopes' => ['total', 'per_serving', 'for_target_servings'],
        ], $issues);
    }

    public function test_unknown_base_servings_preserves_the_recipe_total(): void
    {
        $owner = $this->createApiUser();
        $recipe = Recipe::factory()->for($owner)->incomplete()->create();
        $this->addIngredient($recipe, Ingredient::factory()->withNutrition()->create(), 'g', '250');
        $headers = $this->bearerHeaders($owner);

        foreach (['', '?servings=6'] as $query) {
            $this->getJson("/api/recipes/{$recipe->id}/nutrition".$query, $headers)
                ->assertOk()
                ->assertJsonPath('data.base_servings', null)
                ->assertJsonPath('data.target_servings', null)
                ->assertJsonPath('data.status', 'partial')
                ->assertJsonPath('data.total.status', 'complete')
                ->assertJsonPath('data.total.energy_kcal.value', '375.0000')
                ->assertJsonPath('data.per_serving.status', 'unavailable')
                ->assertJsonPath('data.for_target_servings.energy_kcal.value', null)
                ->assertJsonPath('data.issues.0.code', 'missing_servings')
                ->assertJsonPath('data.issues.0.scopes', ['per_serving', 'for_target_servings']);
        }
    }

    public function test_empty_and_unconvertible_recipes_do_not_return_zero_totals(): void
    {
        $owner = $this->createApiUser();
        $recipe = Recipe::factory()->for($owner)->create();
        $url = "/api/recipes/{$recipe->id}/nutrition";
        $headers = $this->bearerHeaders($owner);

        $this->getJson($url, $headers)->assertOk()
            ->assertJsonPath('data.status', 'unavailable')
            ->assertJsonPath('data.total.energy_kcal.value', null)
            ->assertJsonPath('data.issues.0.code', 'no_ingredients');

        $product = Ingredient::factory()->withNutrition()->create();
        $this->addIngredient($recipe, $product, 'g', '100')->update(['quantity' => null]);
        $this->addIngredient($recipe, $product, 'g', '100')->update(['unit_id' => null]);
        $this->addIngredient($recipe, $product, 'kg', '100000');

        $this->getJson($url, $headers)->assertOk()
            ->assertJsonPath('data.status', 'unavailable')
            ->assertJsonPath('data.total.protein_g', ['value' => null, 'status' => 'unavailable'])
            ->assertJsonPath('data.issues.0.code', 'missing_quantity')
            ->assertJsonPath('data.issues.1.code', 'missing_unit')
            ->assertJsonPath('data.issues.2.code', 'result_out_of_range');
    }

    public function test_reads_current_quantities_units_servings_nutrients_and_conversion_factors(): void
    {
        $recipe = Recipe::factory()->create(['servings' => 3]);
        $product = Ingredient::factory()->withDensity('0.8')->withNutrition(['protein_g' => '10'])->create();
        $volume = $this->addIngredient($recipe, $product, 'ml', '125');
        $volume->update(['normalized_quantity' => '125', 'normalized_unit_id' => $volume->unit_id]);
        $piece = $this->addIngredient($recipe, $product, 'clove', '2');
        $conversion = IngredientUnitConversion::factory()->for($product)->for($piece->unit)->gramsOnly('50')->create();
        $mass = $this->addIngredient($recipe, $product, 'kg', '0.1');
        $calculator = app(RecipeNutritionCalculator::class);

        $first = $calculator->calculate($recipe->id, 2);
        $this->assertTrue($first->total->nutrients['protein_g']['value']->isEqualTo(30));
        $this->assertTrue($first->forTargetServings->nutrients['protein_g']['value']->isEqualTo(20));

        $product->update(['density_g_per_ml' => '1.6']);
        $conversion->update(['grams_per_unit' => '25']);
        $product->nutrition()->update(['protein_g' => '20']);
        $mass->update(['unit_id' => $this->unit('g')->id, 'quantity' => '150']);
        $recipe->update(['servings' => 4]);
        $this->addIngredient($recipe, $product, 'g', '100');

        $next = $calculator->calculate($recipe->id, 6);
        $this->assertTrue($next->total->nutrients['protein_g']['value']->isEqualTo(100));
        $this->assertTrue($next->perServing->nutrients['protein_g']['value']->isEqualTo(25));
        $this->assertTrue($next->forTargetServings->nutrients['protein_g']['value']->isEqualTo(150));
        $this->assertSame('125.000000', $volume->fresh()->normalized_quantity);

        $piece->delete();
        $this->assertTrue($calculator->calculate($recipe->id)->total->nutrients['protein_g']['value']->isEqualTo(90));
    }

    public function test_access_and_query_validation_follow_the_cookbook_contract(): void
    {
        $owner = $this->createApiUser();
        $other = $this->createApiUser();
        $admin = $this->createApiUser(admin: true);
        $private = Recipe::factory()->for($owner)->private()->create();
        $public = Recipe::factory()->for($owner)->public()->create();
        $system = Recipe::factory()->system()->imported()->create();
        $url = "/api/recipes/{$private->id}/nutrition";

        // Guests can read nutrition for public/system recipes, get 404 for private, and 401 on invalid token
        $this->getJson("/api/recipes/{$public->id}/nutrition")->assertOk();
        $this->getJson("/api/recipes/{$system->id}/nutrition")->assertOk();
        $this->getJson($url.'?servings=0')->assertNotFound();
        $this->withHeaders(['Authorization' => 'Bearer invalid.token.value'])
            ->getJson("/api/recipes/{$public->id}/nutrition")
            ->assertUnauthorized();

        foreach ([$other, $admin] as $user) {
            $headers = $this->bearerHeaders($user);
            $this->getJson($url.'?servings=0', $headers)->assertNotFound();
            $this->getJson("/api/recipes/{$public->id}/nutrition", $headers)->assertOk();
            $this->getJson("/api/recipes/{$system->id}/nutrition", $headers)->assertOk();
        }

        $headers = $this->bearerHeaders($owner);
        foreach (['servings=0', 'servings=-1', 'servings=101', 'servings=1.5', 'servings=', 'servings[]=1', 'extra=1'] as $query) {
            $this->getJson($url.'?'.$query, $headers)
                ->assertUnprocessable()
                ->assertJsonPath('error.code', 'validation_failed');
        }
        $this->getJson($url.'?servings=1', $headers)->assertOk()->assertJsonPath('data.target_servings', 1);
        $this->getJson($url.'?servings=100', $headers)->assertOk()->assertJsonPath('data.target_servings', 100);
        $this->getJson('/api/recipes/999999999/nutrition', $headers)->assertNotFound();
        $this->getJson("/api/recipes/{$private->id}/scaled", $headers)->assertUnprocessable();
        $this->getJson("/api/recipes/{$private->id}", $headers)->assertOk()->assertJsonMissingPath('data.nutrition');
    }

    private function addIngredient(Recipe $recipe, Ingredient $product, string $unit, string $quantity): RecipeIngredient
    {
        return RecipeIngredient::factory()->for($recipe)->for($product)->for($this->unit($unit))
            ->create(['quantity' => $quantity]);
    }

    private function unit(string $code): Unit
    {
        return Unit::query()->where('code', $code)->firstOrFail();
    }
}

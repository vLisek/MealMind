<?php

namespace Tests\Feature;

use App\Enums\UnitDimension;
use App\Models\Ingredient;
use App\Models\Recipe;
use App\Models\RecipeIngredient;
use App\Models\Unit;
use App\Models\User;
use App\Services\Recipes\RecipeNutritionCalculator;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\InteractsWithRecipeApi;
use Tests\TestCase;

class RecipeNutritionConcurrencyTest extends TestCase
{
    use InteractsWithRecipeApi;

    private const WRITER = 'recipe_nutrition_writer';

    private ?User $owner = null;

    private ?User $viewer = null;

    private ?Ingredient $product = null;

    private ?Recipe $recipe = null;

    private ?Unit $createdGram = null;

    private RecipeIngredient $ingredient;

    protected function setUp(): void
    {
        parent::setUp();

        $this->assertSame('mealmind_test', DB::selectOne('SELECT current_database() AS name')->name);
        $this->assertSame(0, DB::connection()->transactionLevel());
        $this->artisan('migrate', ['--force' => true])->assertExitCode(0);
        config(['database.connections.'.self::WRITER => config('database.connections.pgsql')]);

        // The second connection must be able to see the committed fixtures.
        $this->owner = $this->createApiUser();
        $this->recipe = Recipe::factory()->for($this->owner)->public()->create(['servings' => 4]);
        $this->product = Ingredient::factory()->withNutrition(['energy_kcal' => '100'])->create();
        $gram = Unit::query()->where('dimension', UnitDimension::Mass->value)->where('is_base', true)->first();
        if ($gram === null) {
            $this->createdGram = Unit::factory()->base()->create();
            $gram = $this->createdGram;
        }
        $this->ingredient = RecipeIngredient::factory()->for($this->recipe)->for($this->product)->for($gram)
            ->create(['quantity' => '100']);
    }

    protected function tearDown(): void
    {
        try {
            DB::purge(self::WRITER);
            $this->recipe?->delete();
            $this->product?->delete();
            $this->createdGram?->delete();
            $this->viewer?->delete();
            $this->owner?->delete();
        } finally {
            parent::tearDown();
        }
    }

    public function test_in_flight_public_read_only_returns_the_authorized_version(): void
    {
        $this->viewer = $this->createApiUser();
        $headers = $this->bearerHeaders($this->viewer);
        $url = "/api/recipes/{$this->recipe->id}/nutrition";
        $committed = false;
        $this->commitAfterFirstRecipeRead(['visibility' => 'private'], '350', $committed);

        $this->getJson($url, $headers)
            ->assertOk()
            ->assertJsonPath('data.total.energy_kcal.value', '100.0000');

        $this->assertTrue($committed);
        $this->getJson($url, $headers)->assertNotFound();
        $this->getJson($url, $this->bearerHeaders($this->owner))
            ->assertOk()
            ->assertJsonPath('data.total.energy_kcal.value', '350.0000');
    }

    public function test_servings_and_quantities_come_from_the_same_snapshot(): void
    {
        $committed = false;
        $this->commitAfterFirstRecipeRead(['servings' => 8], '200', $committed);
        $calculator = app(RecipeNutritionCalculator::class);

        $before = $calculator->calculate($this->recipe->id);
        $this->assertTrue($committed);
        $this->assertSame(4, $before->baseServings);
        $this->assertTrue($before->total->nutrients['energy_kcal']['value']->isEqualTo(100));
        $this->assertTrue($before->perServing->nutrients['energy_kcal']['value']->isEqualTo(25));

        $after = $calculator->calculate($this->recipe->id);
        $this->assertSame(8, $after->baseServings);
        $this->assertTrue($after->total->nutrients['energy_kcal']['value']->isEqualTo(200));
        $this->assertTrue($after->perServing->nutrients['energy_kcal']['value']->isEqualTo(25));
    }

    /**
     * Commits on a separate PostgreSQL connection before the reader continues past its first SELECT.
     *
     * @param  array<string, int|string>  $recipeChanges
     */
    private function commitAfterFirstRecipeRead(array $recipeChanges, string $quantity, bool &$committed): void
    {
        $reader = DB::getDefaultConnection();
        DB::listen(function (QueryExecuted $event) use ($reader, $recipeChanges, $quantity, &$committed): void {
            if ($committed || $event->connectionName !== $reader || ! preg_match('/\bfrom\s+"?recipes\b/i', $event->sql)) {
                return;
            }

            $writer = DB::connection(self::WRITER);
            $writer->transaction(function () use ($writer, $recipeChanges, $quantity): void {
                $writer->table('recipes')->where('id', $this->recipe->id)->update($recipeChanges);
                $writer->table('recipe_ingredients')->where('id', $this->ingredient->id)->update(['quantity' => $quantity]);
            });
            $committed = true;
        });
    }
}

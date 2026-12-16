<?php

namespace Tests\Feature;

use App\Enums\ConversionFailure;
use App\Models\Ingredient;
use App\Models\IngredientUnitConversion;
use App\Models\Unit;
use App\Models\User;
use App\Services\Ingredients\IngredientCandidateFinder;
use App\Services\Units\ConversionResult;
use App\Services\Units\UnitConversionService;
use App\Services\Units\UnitResolver;
use Database\Seeders\UnitSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\AuthenticatesWithJwt;
use Tests\TestCase;

/**
 * Conversion against products managed through the catalog API (#45).
 */
class UnitConversionCatalogIntegrationTest extends TestCase
{
    use AuthenticatesWithJwt;
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $this->configureJwt();
        $this->seed(UnitSeeder::class);

        $this->admin = User::factory()->admin()->create();
    }

    public function test_density_entered_in_the_catalog_is_used_immediately(): void
    {
        $id = $this->create(['name' => 'Rapeseed oil'])->json('data.id');

        $this->assertSame(ConversionFailure::MissingDensity, $this->grams('1', 'cup_metric', $id)->failure);

        foreach (['0.92' => '230.000000', '0.911' => '227.750000'] as $density => $expected) {
            $this->patchJson("/api/admin/ingredients/{$id}", ['density_g_per_ml' => (string) $density], $this->bearer($this->admin))
                ->assertOk();

            $this->assertSame($expected, $this->grams('1', 'cup_metric', $id)->quantity);
        }

        $this->patchJson("/api/admin/ingredients/{$id}", ['density_g_per_ml' => null], $this->bearer($this->admin))
            ->assertOk();

        $this->assertSame(ConversionFailure::MissingDensity, $this->grams('1', 'cup_metric', $id)->failure);
    }

    public function test_a_polish_alias_and_unit_label_lead_to_grams(): void
    {
        $this->create([
            'name' => 'Sunflower oil',
            'density_g_per_ml' => '0.92',
            'aliases' => [['name' => 'Olej słonecznikowy', 'locale' => 'pl']],
        ]);

        $candidates = app(IngredientCandidateFinder::class)->findExact('olej slonecznikowy');
        $unit = app(UnitResolver::class)->resolve('łyżki')->unit;
        $result = app(UnitConversionService::class)->toGrams('2', $unit, $candidates->sole());

        $this->assertSame('27.600000', $result->quantity);
    }

    public function test_a_deactivated_product_still_converts(): void
    {
        $id = $this->create(['name' => 'Honey', 'density_g_per_ml' => '1.42', 'is_active' => false])->json('data.id');

        $this->assertSame('7.100000', $this->grams('1', 'tsp', $id)->quantity);
    }

    public function test_deleting_a_product_removes_its_conversions(): void
    {
        $id = $this->create(['name' => 'Egg'])->json('data.id');
        $conversion = new IngredientUnitConversion(['grams_per_unit' => '55']);
        $conversion->ingredient()->associate($id);
        $conversion->unit()->associate($this->unit('piece'));
        $conversion->save();

        $this->assertSame('110.000000', $this->grams('2', 'piece', $id)->quantity);

        $this->deleteJson("/api/admin/ingredients/{$id}", [], $this->bearer($this->admin))->assertOk();

        $this->assertDatabaseCount('ingredient_unit_conversions', 0);
    }

    private function create(array $payload): TestResponse
    {
        return $this->postJson('/api/admin/ingredients', $payload, $this->bearer($this->admin))->assertCreated();
    }

    private function unit(string $code): Unit
    {
        return Unit::query()->where('code', $code)->firstOrFail();
    }

    private function grams(string $quantity, string $code, int $ingredientId): ConversionResult
    {
        return app(UnitConversionService::class)
            ->toGrams($quantity, $this->unit($code), Ingredient::query()->findOrFail($ingredientId));
    }
}

<?php

namespace Tests\Feature;

use App\Enums\ConversionFailure;
use App\Exceptions\Ingredients\InvalidDecimalValue;
use App\Models\Ingredient;
use App\Models\IngredientUnitConversion;
use App\Models\Recipe;
use App\Models\RecipeIngredient;
use App\Models\Unit;
use App\Services\Units\RecipeIngredientNormalizer;
use App\Services\Units\UnitConversionService;
use App\Services\Units\UnitResolver;
use Brick\Math\BigDecimal;
use Database\Seeders\RecipesDataTestSeeder;
use Database\Seeders\UnitSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class RecipeIngredientNormalizerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(UnitSeeder::class);
    }

    /**
     * @return array<string, array{string, string, string, string}>
     */
    public static function normalizable(): array
    {
        return [
            'mass' => ['1.5', 'kg', '1500.000000', 'g'],
            'volume' => ['2', 'tbsp', '30.000000', 'ml'],
            'count' => ['0.5', 'dozen', '6.000000', 'piece'],
            'base unit' => ['3', 'piece', '3.000000', 'piece'],
        ];
    }

    #[DataProvider('normalizable')]
    public function test_fills_the_pair_in_the_base_unit_of_the_same_dimension(
        string $quantity,
        string $code,
        string $expected,
        string $base,
    ): void {
        $row = $this->row($quantity, $code);

        $this->assertNull($this->apply($row));
        $row->save();
        $row->refresh();

        $this->assertSame($expected, $row->normalized_quantity);
        $this->assertSame($base, $row->normalizedUnit->code);
        $this->assertSame($code, $row->unit->code);
        $this->assertTrue(BigDecimal::of($quantity)->isEqualTo($row->quantity));
    }

    /**
     * @return array<string, array{?string, ?string, ConversionFailure}>
     */
    public static function notNormalizable(): array
    {
        return [
            'no quantity' => [null, 'g', ConversionFailure::MissingQuantity],
            'no unit' => ['2', null, ConversionFailure::MissingUnit],
            'pinch' => ['1', 'pinch', ConversionFailure::MissingIngredient],
            'clove' => ['2', 'clove', ConversionFailure::MissingIngredient],
            'too large for the column' => ['99999999', 'kg', ConversionFailure::ResultOutOfRange],
            'rounds to zero' => ['0.0001', 'mg', ConversionFailure::ResultOutOfRange],
        ];
    }

    #[DataProvider('notNormalizable')]
    public function test_clears_a_stale_pair_and_keeps_the_source_values(
        ?string $quantity,
        ?string $code,
        ConversionFailure $reason,
    ): void {
        $row = $this->row($quantity, $code);
        $row->normalized_quantity = '5.000000';
        $row->normalized_unit_id = $this->unit('g')->id;
        $row->source_quantity_text = 'do smaku';

        $this->assertSame($reason, $this->apply($row));
        $row->save();
        $row->refresh();

        $this->assertNull($row->normalized_quantity);
        $this->assertNull($row->normalized_unit_id);
        $this->assertSame($quantity === null, $row->quantity === null);
        $this->assertSame($code, $row->unit?->code);
        $this->assertSame('do smaku', $row->source_quantity_text);
    }

    /**
     * @return array<string, array{mixed}>
     */
    public static function invalidQuantities(): array
    {
        return [
            'zero' => ['0'],
            'negative' => ['-2'],
            'seven places' => ['1.0000001'],
            'comma' => ['1,5'],
            'float' => [1.5],
        ];
    }

    #[DataProvider('invalidQuantities')]
    public function test_rejects_invalid_quantities_instead_of_rounding(mixed $quantity): void
    {
        $row = $this->row(null, 'g');
        $row->quantity = $quantity;

        $this->expectException(InvalidDecimalValue::class);

        $this->apply($row);
    }

    /**
     * @return array<string, array{string, ?string}>
     */
    public static function zeroQuantities(): array
    {
        return [
            'convertible unit' => ['0', 'g'],
            'no unit' => ['0', null],
            'unit without a factor' => ['0', 'pinch'],
            'written with places' => ['0.000000', 'pinch'],
        ];
    }

    #[DataProvider('zeroQuantities')]
    public function test_rejects_zero_whether_or_not_it_could_be_converted(string $quantity, ?string $code): void
    {
        $row = $this->row($quantity, $code);

        $this->expectException(InvalidDecimalValue::class);

        $this->apply($row);
    }

    public function test_changed_product_data_leaves_stored_values_valid(): void
    {
        $oil = Ingredient::factory()->create(['density_g_per_ml' => '0.92']);
        $row = $this->row('2', 'tbsp', $oil);
        $this->apply($row);
        $row->save();

        $oil->update(['density_g_per_ml' => '0.9']);
        $conversion = new IngredientUnitConversion(['grams_per_unit' => '14']);
        $conversion->ingredient()->associate($oil);
        $conversion->unit()->associate($this->unit('tbsp'));
        $conversion->save();

        $row->refresh();
        $this->assertNull($this->apply($row));
        $this->assertFalse($row->isDirty());
        $this->assertSame('28.000000', app(UnitConversionService::class)
            ->toGrams($row->quantity, $row->unit, $row->ingredient)->quantity);
    }

    public function test_imported_label_that_is_not_recognised_keeps_its_text(): void
    {
        $unit = app(UnitResolver::class)->resolve('cup')->unit;
        $row = $this->row('2', null);
        $row->unit_id = $unit?->id;
        $row->source_quantity_text = '2 cups';

        $this->assertSame(ConversionFailure::MissingUnit, $this->apply($row));
        $row->save();

        $this->assertSame('2 cups', $row->fresh()->source_quantity_text);
    }

    public function test_seeded_recipe_data_matches_the_normalizer(): void
    {
        $this->seed(RecipesDataTestSeeder::class);

        $rows = RecipeIngredient::query()->get();
        $this->assertNotEmpty($rows);

        foreach ($rows as $row) {
            $this->apply($row);
            $this->assertFalse($row->isDirty(), "Recipe ingredient {$row->id} differs from the normalizer.");
        }
    }

    private function apply(RecipeIngredient $row): ?ConversionFailure
    {
        return app(RecipeIngredientNormalizer::class)->apply($row);
    }

    private function unit(string $code): Unit
    {
        return Unit::query()->where('code', $code)->firstOrFail();
    }

    private function row(?string $quantity, ?string $code, ?Ingredient $ingredient = null): RecipeIngredient
    {
        $row = new RecipeIngredient([
            'ingredient_id' => ($ingredient ?? Ingredient::factory()->create())->id,
            'unit_id' => $code === null ? null : $this->unit($code)->id,
            'quantity' => $quantity,
            'position' => 1,
        ]);
        $row->recipe()->associate(Recipe::factory()->create());

        return $row;
    }
}

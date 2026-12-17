<?php

namespace Tests\Feature;

use App\Enums\ScalingFailure;
use App\Exceptions\Ingredients\InvalidDecimalValue;
use App\Exceptions\Units\InvalidServings;
use App\Models\Ingredient;
use App\Models\Recipe;
use App\Models\RecipeIngredient;
use App\Models\Unit;
use App\Services\Recipes\RecipeScaler;
use App\Services\Units\UnitConversionService;
use Database\Seeders\UnitSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class RecipeScalerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(UnitSeeder::class);
    }

    /**
     * @return array<string, array{int, int, string, string}>
     */
    public static function scalings(): array
    {
        return [
            'double' => [2, 4, '150', '300.000000'],
            'halve' => [4, 2, '150', '75.000000'],
            'fraction above one' => [2, 3, '0.5', '0.750000'],
            'fraction below one' => [3, 2, '100', '66.666667'],
            'unchanged' => [4, 4, '1.234567', '1.234567'],
        ];
    }

    #[DataProvider('scalings')]
    public function test_scales_proportionally(int $base, int $target, string $quantity, string $expected): void
    {
        $recipe = $this->recipe($base, [$quantity]);

        $scaled = app(RecipeScaler::class)->scale($recipe, $target);

        $this->assertNull($scaled->failure);
        $this->assertSame($base, $scaled->baseServings);
        $this->assertSame($target, $scaled->targetServings);
        $this->assertSame($expected, $scaled->ingredients[0]->quantity);
        $this->assertNull($scaled->ingredients[0]->failure);
    }

    public function test_keeps_order_units_and_products_and_writes_nothing(): void
    {
        $recipe = $this->recipe(2, ['100', null, '3']);
        $stored = DB::table('recipe_ingredients')->orderBy('id')->get()->toJson();
        DB::enableQueryLog();

        $scaled = app(RecipeScaler::class)->scale($recipe, 6);

        $this->assertSame(
            $recipe->ingredients->pluck('id')->all(),
            array_map(fn ($item): int => $item->source->id, $scaled->ingredients),
        );
        $this->assertSame(['300.000000', null, '9.000000'], array_column($scaled->ingredients, 'quantity'));
        $this->assertSame(ScalingFailure::MissingQuantity, $scaled->ingredients[1]->failure);

        foreach ($scaled->ingredients as $item) {
            $this->assertFalse($item->source->isDirty());
        }

        $this->assertSame('100.000000', $scaled->ingredients[0]->source->quantity);
        $this->assertSame(2, $recipe->servings);
        $this->assertEmpty(array_filter(
            DB::getQueryLog(),
            fn (array $query): bool => preg_match('/\A(insert|update|delete)\b/i', $query['query']) === 1,
        ));
        $this->assertSame($stored, DB::table('recipe_ingredients')->orderBy('id')->get()->toJson());
    }

    public function test_exact_value_converts_without_accumulated_rounding(): void
    {
        $recipe = $this->recipe(3, ['1']);
        $scaled = app(RecipeScaler::class)->scale($recipe, 1);

        $grams = app(UnitConversionService::class)->convert(
            $scaled->ingredients[0]->exact,
            Unit::query()->where('code', 'kg')->firstOrFail(),
            Unit::query()->where('code', 'g')->firstOrFail(),
        );

        $this->assertSame('0.333333', $scaled->ingredients[0]->quantity);
        $this->assertSame('333.333333', $grams->quantity);
        $this->assertTrue($grams->exact->multipliedBy(3)->isEqualTo(1000));
    }

    public function test_unrepresentable_quantities_are_reported_per_ingredient(): void
    {
        $recipe = $this->recipe(1000, ['0.000001', '1000']);
        $down = app(RecipeScaler::class)->scale($recipe, 1);
        $up = app(RecipeScaler::class)->scale($this->recipe(1, ['99999999', '1']), 2);

        foreach ([$down->ingredients[0], $up->ingredients[0]] as $item) {
            $this->assertSame(ScalingFailure::ResultOutOfRange, $item->failure);
            $this->assertNull($item->quantity);
            $this->assertNull($item->exact);
        }

        $this->assertSame('1.000000', $down->ingredients[1]->quantity);
        $this->assertSame('2.000000', $up->ingredients[1]->quantity);
    }

    public function test_rejects_a_zero_quantity_on_an_unsaved_ingredient(): void
    {
        $recipe = new Recipe(['servings' => 2]);
        $recipe->setRelation('ingredients', collect([
            new RecipeIngredient(['quantity' => '0', 'position' => 1]),
        ]));

        $this->expectException(InvalidDecimalValue::class);

        app(RecipeScaler::class)->scale($recipe, 4);
    }

    public function test_recipe_without_servings_is_not_scaled(): void
    {
        $scaled = app(RecipeScaler::class)->scale($this->recipe(null, ['1']), 4);

        $this->assertSame(ScalingFailure::MissingServings, $scaled->failure);
        $this->assertNull($scaled->factor);
        $this->assertSame([], $scaled->ingredients);
    }

    /**
     * @return array<string, array{?int, int}>
     */
    public static function invalidServings(): array
    {
        return [
            'zero target' => [2, 0],
            'negative target' => [2, -1],
            'zero target without base' => [null, 0],
            'zero base' => [0, 2],
        ];
    }

    #[DataProvider('invalidServings')]
    public function test_rejects_invalid_servings(?int $base, int $target): void
    {
        $recipe = new Recipe(['servings' => $base]);

        $this->expectException(InvalidServings::class);

        app(RecipeScaler::class)->scale($recipe, $target);
    }

    /**
     * @param  list<?string>  $quantities
     */
    private function recipe(?int $servings, array $quantities): Recipe
    {
        $recipe = Recipe::factory()->create(['servings' => $servings]);
        $gram = Unit::query()->where('code', 'g')->firstOrFail();

        foreach ($quantities as $index => $quantity) {
            RecipeIngredient::factory()->for($recipe)->for(Ingredient::factory())->create([
                'unit_id' => $gram->id,
                'quantity' => $quantity,
                'position' => $index + 1,
            ]);
        }

        return $recipe->fresh();
    }
}

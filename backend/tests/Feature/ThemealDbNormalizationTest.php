<?php

namespace Tests\Feature;

use App\Models\Ingredient;
use App\Models\IngredientSource;
use App\Models\IngredientUnitConversion;
use App\Models\Unit;
use App\Services\ThemealDb\CategoryMapper;
use App\Services\ThemealDb\CountableIngredients;
use App\Services\ThemealDb\IngredientMatcher;
use App\Services\ThemealDb\IngredientNameMap;
use App\Services\ThemealDb\MeasureParser;
use Database\Seeders\UnitSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ThemealDbNormalizationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(UnitSeeder::class);
    }

    /**
     * @return array<string, array{string, string, string}>
     */
    public static function parsedMeasures(): array
    {
        return [
            'metric spoon' => ['1 tsp', '1.000000', 'tsp'],
            'table spoon alias' => ['2 tbs', '2.000000', 'tbsp'],
            'other alias' => ['2 tblsp', '2.000000', 'tbsp'],
            'third alias' => ['1 tbls', '1.000000', 'tbsp'],
            'double space' => ['3  tablespoons', '3.000000', 'tbsp'],
            'cup' => ['1 cup', '1.000000', 'cup_metric'],
            'attached unit' => ['100g', '100.000000', 'g'],
            'bare count' => ['2', '2.000000', 'piece'],
            'count with preparation' => ['1 finely chopped', '1.000000', 'piece'],
            'free range' => ['2 free-range', '2.000000', 'piece'],
            'fraction' => ['1/2 tsp', '0.500000', 'tsp'],
            'third' => ['1/3 cup', '0.333333', 'cup_metric'],
            'mixed' => ['1 1/2 cups', '1.500000', 'cup_metric'],
            'hyphenated mixed' => ['2-1/2 cups', '2.500000', 'cup_metric'],
            'unicode fraction' => ['½ tsp', '0.500000', 'tsp'],
            'unicode mixed' => ['1½ tbsp', '1.500000', 'tbsp'],
            'decimal' => ['2.5 tbsp', '2.500000', 'tbsp'],
            'metric first' => ['75g/3oz', '75.000000', 'g'],
            'metric first with fraction' => ['50g/1¾oz', '50.000000', 'g'],
            'metric second' => ['8 oz/225g', '225.000000', 'g'],
            'size before unit' => ['1 heaped tsp', '1.000000', 'tsp'],
            'unit with preparation' => ['3 tblsp chopped', '3.000000', 'tbsp'],
            'clove' => ['2 cloves minced', '2.000000', 'clove'],
            'can' => ['1 Can', '1.000000', 'can'],
            'metric in parentheses' => ['8 oz (225g)', '225.000000', 'g'],
            'metric in parentheses with a note' => ['1 cup (about 250 ml) sifted', '250.000000', 'ml'],
            'can with its size' => ['1 can 400g', '1.000000', 'can'],
            'parenthetical' => ['1 (14 oz) can', '1.000000', 'can'],
            'litre' => ['1 L', '1.000000', 'l'],
            'ounces' => ['16 ounces', '16.000000', 'oz'],
        ];
    }

    #[DataProvider('parsedMeasures')]
    public function test_clear_measures_are_parsed(string $text, string $quantity, string $unit): void
    {
        $parsed = app(MeasureParser::class)->parse($text, countable: true);

        $this->assertSame('parsed', $parsed->status->value, $text);
        $this->assertSame([$quantity, $unit], [$parsed->quantity, $parsed->unitCode]);
    }

    /**
     * @return array<string, array{?string, string}>
     */
    public static function unknownMeasures(): array
    {
        return [
            'null' => [null, 'missing'],
            'blank' => ["  \u{00A0} ", 'missing'],
            'to taste' => ['To taste', 'descriptive'],
            'pinch alone' => ['Pinch', 'descriptive'],
            'handful alone' => ['Handful', 'descriptive'],
            'juice of' => ['Juice of 1', 'descriptive'],
            'unknown unit' => ['1 knob', 'descriptive'],
            'parts' => ['2 parts', 'descriptive'],
            'ambiguous fluid ounce' => ['2 fl oz', 'descriptive'],
            'range' => ['2-3 tbsp', 'ambiguous'],
            'word range' => ['1 to 2 tsp', 'ambiguous'],
            'multiplier' => ['2 x 400g', 'ambiguous'],
            'comma' => ['1,5 kg', 'ambiguous'],
            'sum' => ['1 cup + 2 tbsp', 'ambiguous'],
            'pounds and ounces' => ['3lb 5oz', 'ambiguous'],
            'range repeating the unit' => ['1 clove to 2 cloves', 'ambiguous'],
            'joined amounts' => ['1 cup plus 2 tbsp', 'ambiguous'],
            'zero' => ['0 g', 'invalid'],
            'division by zero' => ['1/0 cup', 'invalid'],
            'too big' => ['999999999 g', 'invalid'],
        ];
    }

    #[DataProvider('unknownMeasures')]
    public function test_unclear_measures_stay_unknown(?string $text, string $status): void
    {
        $parsed = app(MeasureParser::class)->parse($text);

        $this->assertSame($status, $parsed->status->value, (string) $text);
        $this->assertNull($parsed->quantity);
        $this->assertNull($parsed->unitCode);
    }

    public function test_a_bare_number_means_pieces_only_for_countable_ingredients(): void
    {
        $parser = app(MeasureParser::class);
        $countable = app(CountableIngredients::class);
        $bun = Ingredient::factory()->create(['name' => 'Bun', 'normalized_name' => 'bun']);
        $this->assertFalse($countable->includes('Bun', $bun->id));

        $conversion = new IngredientUnitConversion(['grams_per_unit' => '60', 'source' => 'test']);
        $conversion->ingredient_id = $bun->id;
        $conversion->unit_id = Unit::query()->where('code', 'piece')->value('id');
        $conversion->save();

        $this->assertTrue($countable->includes('Bun', $bun->id));
        $this->assertTrue($countable->includes('Eggs', null));
        $this->assertFalse($countable->includes('Salt', null));

        foreach (['1', '2 large'] as $text) {
            $this->assertNull($parser->parse($text)->quantity, $text);
            $this->assertSame('piece', $parser->parse($text, countable: true)->unitCode, $text);
        }
    }

    public function test_reviewed_map_picks_the_usda_product(): void
    {
        $salt = $this->usdaProduct('Salt, table', '173468');
        Ingredient::factory()->create(['name' => 'salt', 'normalized_name' => 'salt']);

        $this->assertSame($salt->id, app(IngredientMatcher::class)->match('  Salt '));
    }

    public function test_exact_name_needs_a_single_active_candidate(): void
    {
        $only = Ingredient::factory()->create(['name' => 'Tofu', 'normalized_name' => 'tofu']);
        Ingredient::factory()->count(2)->create(['name' => 'Kale', 'normalized_name' => 'kale']);
        Ingredient::factory()->create(['name' => 'Miso', 'normalized_name' => 'miso', 'is_active' => false]);
        $alias = Ingredient::factory()->create(['name' => 'Ser', 'normalized_name' => 'ser']);
        $alias->aliases()->create(['name' => 'Gruyere', 'normalized_name' => 'gruyere', 'locale' => 'en']);

        $matcher = app(IngredientMatcher::class);

        $this->assertSame($only->id, $matcher->match('TOFU'));
        $this->assertSame($alias->id, $matcher->match('Gruyere'));
        $this->assertNull($matcher->match('Kale'));
        $this->assertNull($matcher->match('Miso'));
        $this->assertNull($matcher->match('Dragon fruit'));
        $this->assertSame(5, Ingredient::query()->count());
    }

    public function test_inactive_mapped_product_is_not_used(): void
    {
        $this->usdaProduct('Salt, table', '173468')->update(['is_active' => false]);

        $this->assertNull(app(IngredientMatcher::class)->match('salt'));
    }

    public function test_map_names_are_unique_and_normalized(): void
    {
        $map = IngredientNameMap::all();
        $names = array_keys($map);

        $this->assertSame($names, array_map(mb_strtolower(...), $names));
        $this->assertSame(count($names), count(array_unique($names)));
    }

    public function test_categories_and_planner_roles(): void
    {
        $this->assertSame(['sniadania', 'breakfast'], [CategoryMapper::categorySlug('Breakfast'), CategoryMapper::mealRole('Breakfast')]);
        $this->assertSame(['desery', 'snack'], [CategoryMapper::categorySlug('Dessert'), CategoryMapper::mealRole('Dessert')]);
        $this->assertSame(['przekaski', 'snack'], [CategoryMapper::categorySlug('Side'), CategoryMapper::mealRole('Side')]);
        $this->assertSame(['obiady', 'main'], [CategoryMapper::categorySlug('Vegan'), CategoryMapper::mealRole('Vegan')]);
        $this->assertSame(['obiady', 'main'], [CategoryMapper::categorySlug('Insects'), CategoryMapper::mealRole('Insects')]);
        $this->assertNull(CategoryMapper::categorySlug(null));
        $this->assertNull(CategoryMapper::categorySlug(''));
        $this->assertNull(CategoryMapper::mealRole(null));
    }

    private function usdaProduct(string $name, string $fdcId): Ingredient
    {
        $product = Ingredient::factory()->create(['name' => $name, 'normalized_name' => mb_strtolower($name)]);
        IngredientSource::factory()->create(['ingredient_id' => $product->id, 'source' => 'usda_fdc', 'external_id' => $fdcId]);

        return $product;
    }
}

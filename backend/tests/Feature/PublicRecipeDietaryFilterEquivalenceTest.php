<?php

namespace Tests\Feature;

use App\Enums\DietaryPropertyStatus;
use App\Models\DietaryProperty;
use App\Models\Ingredient;
use App\Models\IngredientDietaryProperty;
use App\Models\Recipe;
use App\Models\RecipeIngredient;
use App\Models\RecipeTag;
use App\Models\Unit;
use App\Services\Dietary\PublicRecipeDietaryFilter;
use App\Services\Dietary\RecipeDietaryClassifier;
use App\Services\Ingredients\IngredientDietaryPropertyWriter;
use Database\Seeders\DietaryPropertySeeder;
use Database\Seeders\UnitSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\InteractsWithRecipeApi;
use Tests\TestCase;

/**
 * Verifies exact equivalence between SQL-level `PublicRecipeDietaryFilter` (#50)
 * and `RecipeDietaryClassifier` (#49) across diet hierarchy, conflicts, meat
 * restrictions, undocumented legacy assessments (both positive and excluding),
 * direct unknown with stricter documented inference, descriptive rows,
 * inactive products, and empty recipes.
 */
class PublicRecipeDietaryFilterEquivalenceTest extends TestCase
{
    use InteractsWithRecipeApi, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(UnitSeeder::class);
        $this->seed(DietaryPropertySeeder::class);
    }

    public function test_public_diet_filter_matches_recipe_dietary_classifier_for_every_supported_diet(): void
    {
        $gram = Unit::query()->where('code', 'g')->firstOrFail();
        $writer = app(IngredientDietaryPropertyWriter::class);

        $vegan = DietaryProperty::query()->where('type', 'diet')->where('code', 'vegan')->sole();
        $vegetarian = DietaryProperty::query()->where('type', 'diet')->where('code', 'vegetarian')->sole();
        $pescatarian = DietaryProperty::query()->where('type', 'diet')->where('code', 'pescatarian')->sole();
        $beef = DietaryProperty::query()->where('type', 'restriction')->where('code', 'beef')->sole();
        $pork = DietaryProperty::query()->where('type', 'restriction')->where('code', 'pork')->sole();

        // Products covering all relevant classification states
        $pVegan = Ingredient::factory()->create(['name' => 'Tofu']);
        $writer->write($pVegan->id, $vegan->id, DietaryPropertyStatus::Present, 'review:1');

        $pInactiveVegan = Ingredient::factory()->inactive()->create(['name' => 'Archiwalne tofu']);
        $writer->write($pInactiveVegan->id, $vegan->id, DietaryPropertyStatus::Present, 'review:1');

        $pVegetarian = Ingredient::factory()->create(['name' => 'Ser']);
        $writer->write($pVegetarian->id, $vegetarian->id, DietaryPropertyStatus::Present, 'review:1');

        $pPescatarian = Ingredient::factory()->create(['name' => 'Łosoś']);
        $writer->write($pPescatarian->id, $pescatarian->id, DietaryPropertyStatus::Present, 'review:1');

        $pUnassessed = Ingredient::factory()->create(['name' => 'Woda bez oceny']);

        $pExplicitUnknown = Ingredient::factory()->create(['name' => 'Składnik nieznany']);
        $writer->write($pExplicitUnknown->id, $vegan->id, DietaryPropertyStatus::Unknown);

        // Documented vegan=present + explicit vegetarian=unknown: #49 infers vegetarian=present
        // (with incomplete: true), so diet=vegetarian and diet=pescatarian MUST include it.
        $pVeganDirectUnknownVeg = Ingredient::factory()->create(['name' => 'Wegańskie z unknown veg']);
        $writer->write($pVeganDirectUnknownVeg->id, $vegan->id, DietaryPropertyStatus::Present, 'review:1');
        $writer->write($pVeganDirectUnknownVeg->id, $vegetarian->id, DietaryPropertyStatus::Unknown);

        // Legacy undocumented rows (null source & unicode whitespace source):
        // both positive (present) AND excluding (absent / meat present) evidence without valid source
        // must be ignored as `unknown` just like in IngredientDietaryClassifier (#49).
        $integrity = require database_path('migrations/2026_12_27_100100_enforce_dietary_assessment_integrity.php');
        $integrity->down();
        $pLegacyNullSource = Ingredient::factory()->create(['name' => 'Historyczny bez źródła']);
        IngredientDietaryProperty::factory()->for($pLegacyNullSource)->for($vegan)->present()->create(['source' => null]);
        $pLegacyBlankSource = Ingredient::factory()->create(['name' => 'Historyczny spacja']);
        IngredientDietaryProperty::factory()->for($pLegacyBlankSource)->for($vegan)->present()->create(['source' => "\u{00A0}"]);

        $pLegacyAbsentVeg = Ingredient::factory()->create(['name' => 'Wegańskie z legacy absent veg']);
        IngredientDietaryProperty::factory()->for($pLegacyAbsentVeg)->for($vegan)->present()->create(['source' => 'review:valid']);
        IngredientDietaryProperty::factory()->for($pLegacyAbsentVeg)->for($vegetarian)->absent()->create(['source' => null]);

        $pLegacyAbsentPesc = Ingredient::factory()->create(['name' => 'Wegańskie z legacy absent pesc']);
        IngredientDietaryProperty::factory()->for($pLegacyAbsentPesc)->for($vegan)->present()->create(['source' => 'review:valid']);
        IngredientDietaryProperty::factory()->for($pLegacyAbsentPesc)->for($pescatarian)->absent()->create(['source' => "\u{00A0}"]);

        $pLegacyBeef = Ingredient::factory()->create(['name' => 'Wegańskie z legacy beef']);
        IngredientDietaryProperty::factory()->for($pLegacyBeef)->for($vegan)->present()->create(['source' => 'review:valid']);
        IngredientDietaryProperty::factory()->for($pLegacyBeef)->for($beef)->present()->create(['source' => null]);

        $pLegacyPork = Ingredient::factory()->create(['name' => 'Wegetariańskie z legacy pork']);
        IngredientDietaryProperty::factory()->for($pLegacyPork)->for($vegetarian)->present()->create(['source' => 'review:valid']);
        IngredientDietaryProperty::factory()->for($pLegacyPork)->for($pork)->present()->create(['source' => "\u{00A0}"]);
        $integrity->up();

        // Conflicting diet evidence: vegan=present + vegetarian=absent (no pescatarian assessment)
        $pConflictVeganVeg = Ingredient::factory()->create(['name' => 'Konflikt vegan/veg']);
        $writer->write($pConflictVeganVeg->id, $vegan->id, DietaryPropertyStatus::Present, 'review:a');
        $writer->write($pConflictVeganVeg->id, $vegetarian->id, DietaryPropertyStatus::Absent, 'review:b');

        // Conflicting vegan/veg BUT with uncontested direct pescatarian=present
        $pConflictVeganVegWithPesc = Ingredient::factory()->create(['name' => 'Konflikt vegan/veg + pesc']);
        $writer->write($pConflictVeganVegWithPesc->id, $vegan->id, DietaryPropertyStatus::Present, 'review:a');
        $writer->write($pConflictVeganVegWithPesc->id, $vegetarian->id, DietaryPropertyStatus::Absent, 'review:b');
        $writer->write($pConflictVeganVegWithPesc->id, $pescatarian->id, DietaryPropertyStatus::Present, 'review:c');

        // Conflicting vegetarian=present + pescatarian=absent
        $pConflictVegPesc = Ingredient::factory()->create(['name' => 'Konflikt veg/pesc']);
        $writer->write($pConflictVegPesc->id, $vegetarian->id, DietaryPropertyStatus::Present, 'review:a');
        $writer->write($pConflictVegPesc->id, $pescatarian->id, DietaryPropertyStatus::Absent, 'review:b');

        // Meat evidence overriding/conflicting with diet evidence
        $pBeefConflict = Ingredient::factory()->create(['name' => 'Wołowina z konfliktem']);
        $writer->write($pBeefConflict->id, $vegan->id, DietaryPropertyStatus::Present, 'review:a');
        $writer->write($pBeefConflict->id, $beef->id, DietaryPropertyStatus::Present, 'review:b');

        $pPork = Ingredient::factory()->create(['name' => 'Wieprzowina']);
        $writer->write($pPork->id, $pork->id, DietaryPropertyStatus::Present, 'review:a');

        // Absent meat restriction alone does NOT prove diet compatibility
        $pNoBeefOnly = Ingredient::factory()->create(['name' => 'Bez wołowiny bez oceny diety']);
        $writer->write($pNoBeefOnly->id, $beef->id, DietaryPropertyStatus::Absent, 'review:a');

        // Legitimate vegan=absent + vegetarian=present (e.g. dairy)
        $pDairy = Ingredient::factory()->create(['name' => 'Nabiał']);
        $writer->write($pDairy->id, $vegan->id, DietaryPropertyStatus::Absent, 'review:a');
        $writer->write($pDairy->id, $vegetarian->id, DietaryPropertyStatus::Present, 'review:a');

        $makeRecipe = function (string $title, array $products, bool $withDescriptive = false) use ($gram): Recipe {
            $recipe = Recipe::factory()->public()->create(['title' => $title]);
            $pos = 1;
            foreach ($products as $product) {
                RecipeIngredient::factory()->for($recipe)->for($product)->for($gram)->create(['position' => $pos++]);
            }
            if ($withDescriptive) {
                RecipeIngredient::factory()->for($recipe)->unparsed('Szczypta przyprawy')->create(['position' => $pos]);
            }

            return $recipe;
        };

        // 1. Pure vegan + inactive vegan (matches all 3 diets)
        $rVegan = $makeRecipe('Pure vegan', [$pVegan, $pInactiveVegan]);
        // 2. Documented vegan=present with direct vegetarian=unknown (matches all 3 diets)
        $rVeganUnknownVeg = $makeRecipe('Vegan with direct unknown veg', [$pVeganDirectUnknownVeg]);
        // 3. Documented vegan=present with undocumented legacy excluding evidence (matches all 3 diets)
        $rLegacyAbsentVeg = $makeRecipe('Legacy absent veg ignored', [$pLegacyAbsentVeg]);
        $rLegacyAbsentPesc = $makeRecipe('Legacy absent pesc ignored', [$pLegacyAbsentPesc]);
        $rLegacyBeef = $makeRecipe('Legacy beef ignored', [$pLegacyBeef]);
        // 4. Documented vegetarian=present with undocumented legacy pork (matches vegetarian, pescatarian)
        $rLegacyPork = $makeRecipe('Legacy pork ignored', [$pLegacyPork]);
        // 5. Vegan + vegetarian (matches vegetarian, pescatarian)
        $rVegMix = $makeRecipe('Veg mix', [$pVegan, $pVegetarian, $pDairy]);
        // 6. Vegan + pescatarian (matches only pescatarian)
        $rPescMix = $makeRecipe('Pesc mix', [$pVegan, $pPescatarian]);
        // 7. Empty recipe (matches none)
        $makeRecipe('Empty recipe', []);
        // 8. Vegan + descriptive row (matches none)
        $makeRecipe('Vegan with descriptive', [$pVegan], withDescriptive: true);
        // 9. Vegan + unassessed (matches none)
        $makeRecipe('Vegan with unassessed', [$pVegan, $pUnassessed]);
        // 10. Explicit unknown (matches none)
        $makeRecipe('Explicit unknown', [$pExplicitUnknown]);
        // 11. Legacy undocumented positive rows (matches none)
        $makeRecipe('Legacy null source', [$pLegacyNullSource]);
        $makeRecipe('Legacy blank source', [$pLegacyBlankSource]);
        // 12. Conflict vegan=present + vegetarian=absent (matches none)
        $makeRecipe('Conflict vegan veg', [$pConflictVeganVeg]);
        // 13. Conflict vegan/veg + uncontested pescatarian=present (matches pescatarian only)
        $rConflictWithPesc = $makeRecipe('Conflict with direct pesc', [$pConflictVeganVegWithPesc]);
        // 14. Conflict veg=present + pesc=absent (matches none)
        $makeRecipe('Conflict veg pesc', [$pConflictVegPesc]);
        // 15. Documented meat restrictions (matches none)
        $makeRecipe('Beef conflict', [$pBeefConflict]);
        $makeRecipe('Pork dish', [$pPork]);
        $makeRecipe('Absent beef only', [$pNoBeefOnly]);

        // 16. Misleading title & tag without product assessments (matches none)
        $rMisleading = $makeRecipe('Wegańska zupa vegan', [$pUnassessed]);
        $veganTag = RecipeTag::factory()->create(['name' => 'Wegańskie', 'slug' => 'weganskie']);
        $rMisleading->tags()->attach($veganTag->id);

        // 17. Private vegan recipe (must never appear in public catalog)
        $privateVegan = Recipe::factory()->private()->create(['title' => 'Private vegan']);
        RecipeIngredient::factory()->for($privateVegan)->for($pVegan)->for($gram)->create(['position' => 1]);

        // Compute ground-truth expected sets directly with RecipeDietaryClassifier (#49)
        $dictionary = DietaryProperty::query()->get();
        $classifier = app(RecipeDietaryClassifier::class);
        $publicRecipes = Recipe::query()
            ->where('visibility', 'public')
            ->with('ingredients')
            ->orderBy('id')
            ->get();

        $allIngredientIds = $publicRecipes
            ->flatMap(static fn (Recipe $recipe) => $recipe->ingredients->pluck('ingredient_id'))
            ->filter()
            ->unique()
            ->values();

        $assignments = IngredientDietaryProperty::query()
            ->whereIn('ingredient_id', $allIngredientIds)
            ->get()
            ->groupBy('ingredient_id')
            ->all();

        foreach (PublicRecipeDietaryFilter::SUPPORTED_DIETS as $diet) {
            $expectedIds = [];
            foreach ($publicRecipes as $recipe) {
                $classified = $classifier->classify($dictionary, $recipe->ingredients, $assignments);
                if (($classified['diet:'.$diet]->status ?? null) === DietaryPropertyStatus::Present) {
                    $expectedIds[] = $recipe->id;
                }
            }
            sort($expectedIds);

            $response = $this->getJson("/api/recipes/public?diet={$diet}&per_page=50")->assertOk();
            $actualIds = array_column($response->json('data.items'), 'id');
            sort($actualIds);

            $this->assertSame(
                $expectedIds,
                $actualIds,
                "SQL public diet filter [{$diet}] must match RecipeDietaryClassifier exactly.",
            );
            $this->assertSame(count($expectedIds), $response->json('data.pagination.total'));
        }

        // Sanity checks on expected concrete winners
        $veganIds = array_column($this->getJson('/api/recipes/public?diet=vegan&per_page=50')->json('data.items'), 'id');
        sort($veganIds);
        $expectedVegan = [
            $rVegan->id,
            $rVeganUnknownVeg->id,
            $rLegacyAbsentVeg->id,
            $rLegacyAbsentPesc->id,
            $rLegacyBeef->id,
        ];
        sort($expectedVegan);
        $this->assertSame($expectedVegan, $veganIds);

        $vegIds = array_column($this->getJson('/api/recipes/public?diet=vegetarian&per_page=50')->json('data.items'), 'id');
        sort($vegIds);
        $expectedVeg = [...$expectedVegan, $rLegacyPork->id, $rVegMix->id];
        sort($expectedVeg);
        $this->assertSame($expectedVeg, $vegIds);

        $pescIds = array_column($this->getJson('/api/recipes/public?diet=pescatarian&per_page=50')->json('data.items'), 'id');
        sort($pescIds);
        $expectedPesc = [...$expectedVeg, $rPescMix->id, $rConflictWithPesc->id];
        sort($expectedPesc);
        $this->assertSame($expectedPesc, $pescIds);

        // Edge case: if dietary_properties dictionary is empty, SQL filter returns 0 results just like classifier
        DB::table('ingredient_dietary_properties')->delete();
        DB::table('dietary_properties')->delete();
        $this->getJson('/api/recipes/public?diet=vegan')
            ->assertOk()
            ->assertJsonPath('data.pagination.total', 0);
    }
}

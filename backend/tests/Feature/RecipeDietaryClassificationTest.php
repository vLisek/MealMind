<?php

namespace Tests\Feature;

use App\Enums\DietaryPropertyStatus as Status;
use App\Models\DietaryProperty;
use App\Models\Ingredient;
use App\Models\IngredientDietaryProperty;
use App\Models\Recipe;
use App\Models\RecipeIngredient;
use App\Services\Dietary\RecipeDietaryClassifier;
use App\Services\Ingredients\IngredientDietaryPropertyWriter;
use App\Services\Recipes\RecipeScaler;
use Database\Seeders\DietaryPropertySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class RecipeDietaryClassificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_reads_existing_catalog_evidence_without_looking_at_names_activity_or_quantities(): void
    {
        $this->seed(DietaryPropertySeeder::class);
        $recipe = Recipe::factory()->create(['servings' => 2]);
        $product = Ingredient::factory()->inactive()->create(['name' => 'Vegan composite', 'normalized_name' => 'vegan composite']);
        $unclassified = Ingredient::factory()->create(['name' => 'Milk', 'normalized_name' => 'milk']);
        $milk = DietaryProperty::query()->where('type', 'allergen')->where('code', 'milk')->sole();
        app(IngredientDietaryPropertyWriter::class)->write($product->id, $milk->id, Status::MayContain, 'label:composite');

        $first = RecipeIngredient::factory()->for($recipe)->for($product)->create(['quantity' => '0.000001']);
        $second = RecipeIngredient::factory()->for($recipe)->for($product)->create(['source_ingredient_name' => 'Milk-free']);
        $descriptive = RecipeIngredient::factory()->for($recipe)->unparsed('Milk')->create();
        $missing = RecipeIngredient::factory()->for($recipe)->for($unclassified)->create();
        $recipe->load('ingredients');

        $properties = DietaryProperty::query()->get();
        $assignments = $this->assignments($recipe);
        $classifier = app(RecipeDietaryClassifier::class);
        DB::enableQueryLog();
        DB::flushQueryLog();
        try {
            $result = $classifier->classify($properties, $recipe->ingredients, $assignments);
            $this->assertSame([], DB::getQueryLog());
        } finally {
            DB::disableQueryLog();
        }

        $milkResult = $result['allergen:milk'];
        $this->assertSame(Status::MayContain, $milkResult->status);
        $this->assertSame([$first->id, $second->id], $milkResult->decisiveRecipeIngredientIds);
        $this->assertSame([
            $first->id => 'direct',
            $second->id => 'direct',
            $descriptive->id => 'missing_ingredient',
            $missing->id => 'missing_assessment',
        ], array_column($milkResult->reasons, 'kind', 'recipeIngredientId'));
        $this->assertSame('label:composite', $milkResult->reasons[0]->source);
        $this->assertSame(Status::Unknown, $result['diet:vegan']->status);

        $scaled = app(RecipeScaler::class)->scale($recipe, 8);
        $this->assertSame('0.000004', $scaled->ingredients[0]->quantity);
        $scaledPositions = array_map(static fn ($row) => (clone $row->source)->fill(['quantity' => $row->quantity]), $scaled->ingredients);
        $this->assertEquals($result, $classifier->classify($properties->reverse(), array_reverse($scaledPositions), $assignments));
    }

    public function test_a_new_snapshot_reflects_corrections_and_changed_recipe_ingredients(): void
    {
        $recipe = Recipe::factory()->create();
        $milk = DietaryProperty::factory()->allergen()->create(['code' => 'milk']);
        $position = RecipeIngredient::factory()->for($recipe)->create();
        $replacement = Ingredient::factory()->create();
        $writer = app(IngredientDietaryPropertyWriter::class);
        $assessment = $writer->write($position->ingredient_id, $milk->id, Status::Present, 'label:original');
        $classifier = app(RecipeDietaryClassifier::class);

        $recipe->load('ingredients');
        $originalAssignments = $this->assignments($recipe);
        $this->assertSame(Status::Present, $classifier->classify([$milk], $recipe->ingredients, $originalAssignments)['allergen:milk']->status);

        $writer->correct($writer->readForCorrection($assessment->id), Status::Absent, 'label:revised', 'Reviewed the replacement label.');
        $revised = $classifier->classify([$milk], $recipe->ingredients, $this->assignments($recipe))['allergen:milk'];
        $this->assertSame(Status::Absent, $revised->status);
        $this->assertSame('label:revised', $revised->reasons[0]->source);
        $this->assertSame(Status::Present, $classifier->classify([$milk], $recipe->ingredients, $originalAssignments)['allergen:milk']->status);

        $position->update(['ingredient_id' => $replacement->id]);
        $recipe->load('ingredients');
        $updated = $classifier->classify([$milk], $recipe->ingredients, $this->assignments($recipe))['allergen:milk'];
        $this->assertSame(Status::Unknown, $updated->status);
        $this->assertSame([$position->id], $updated->decisiveRecipeIngredientIds);
        $this->assertSame('missing_assessment', $updated->reasons[0]->kind);
    }

    private function assignments(Recipe $recipe): array
    {
        return IngredientDietaryProperty::query()->whereIn('ingredient_id', $recipe->ingredients->pluck('ingredient_id')->filter())
            ->get()->groupBy('ingredient_id')->all();
    }
}

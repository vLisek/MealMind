<?php

namespace Tests\Unit\Services\Dietary;

use App\Enums\DietaryPropertyStatus as PropertyStatus;
use App\Enums\DietaryPropertyType as Type;
use App\Enums\RecipeCompatibilityStatus as Compatibility;
use App\Models\DietaryProperty;
use App\Models\Ingredient;
use App\Models\IngredientAlias;
use App\Models\RecipeIngredient;
use App\Models\UserProfile;
use App\Services\Dietary\DietaryClassificationReason;
use App\Services\Dietary\DietaryPropertyClassification;
use App\Services\Dietary\IngredientDietaryClassifier;
use App\Services\Dietary\RecipeCompatibilityEvaluator;
use App\Services\Dietary\RecipeDietaryClassifier;
use App\Services\Ingredients\IngredientNameNormalizer;
use PHPUnit\Framework\TestCase;

class RecipeCompatibilityEvaluatorTest extends TestCase
{
    public function test_maps_dictionary_labels_and_codes_by_type_and_keeps_confirmed_and_potential_presence_distinct(): void
    {
        $milk = new DietaryProperty(['type' => Type::Allergen, 'code' => 'milk', 'name' => 'Mleko']);
        $gluten = new DietaryProperty(['type' => Type::Intolerance, 'code' => 'gluten', 'name' => 'Gluten']);
        $pork = new DietaryProperty(['type' => Type::Restriction, 'code' => 'pork', 'name' => 'Wieprzowina']);
        $milkResult = new DietaryPropertyClassification(Type::Allergen, 'milk', PropertyStatus::MayContain, [
            new DietaryClassificationReason('direct', PropertyStatus::MayContain, 'milk', 'label:one', 12),
        ], [12]);
        $profile = new UserProfile([
            'allergies' => ['mleko', 'nieznany alergen'],
            'intolerances' => ['gluten'],
            'food_restrictions' => ['wieprzowina'],
        ]);
        $result = $this->evaluator()->evaluate($profile, [$milk, $gluten, $pork], [
            'allergen:milk' => $milkResult,
            'intolerance:gluten' => new DietaryPropertyClassification(Type::Intolerance, 'gluten', PropertyStatus::Present, []),
            'restriction:pork' => new DietaryPropertyClassification(Type::Restriction, 'pork', PropertyStatus::Absent, []),
        ], []);

        $this->assertSame(Compatibility::Incompatible, $result->status);
        $this->assertSame(['potential_presence', 'unrecognized_requirement', 'confirmed_presence', 'confirmed_absence'], array_column($result->requirements, 'reason'));
        $this->assertSame($milkResult, $result->requirements[0]['classification']);
        $this->assertSame([12], $result->requirements[0]['recipeIngredientIds']);
    }

    public function test_product_restrictions_use_exact_catalog_ids_and_aliases_and_handle_ambiguity(): void
    {
        $product = (new Ingredient(['normalized_name' => 'fasola biala']))->forceFill(['id' => 4]);
        $other = (new Ingredient(['normalized_name' => 'fasola czarna']))->forceFill(['id' => 5]);
        $alias = (new IngredientAlias(['normalized_name' => 'fasola jas']))->forceFill(['ingredient_id' => 4]);
        $profile = new UserProfile(['food_restrictions' => ['fasola jaś', 'ingredient:4', 'fasola']]);
        $result = $this->evaluator()->evaluate($profile, [], [], [$this->position(21, 4), $this->position(22, null)], [$product, $other], [$alias]);

        $this->assertSame(Compatibility::Incompatible, $result->status);
        $this->assertSame(['restricted_product_present', 'restricted_product_present', 'unrecognized_requirement'], array_column($result->requirements, 'reason'));
        $this->assertSame([21], $result->requirements[0]['recipeIngredientIds']);
        $this->assertSame(4, $result->requirements[1]['productId']);

        $profile = new UserProfile(['food_restrictions' => ['fasola jaś']]);
        $result = $this->evaluator()->evaluate($profile, [], [], [$this->position(22, null)], [$product], [$alias]);
        $this->assertSame(Compatibility::Unknown, $result->status);
        $this->assertSame([22], $result->requirements[0]['recipeIngredientIds']);
        $this->assertSame(Compatibility::Compatible, $this->evaluator()->evaluate($profile, [], [], [$this->position(23, 5)], [$product], [$alias])->status);

        $ambiguous = (new IngredientAlias(['normalized_name' => 'fasola jas']))->forceFill(['ingredient_id' => 5]);
        $result = $this->evaluator()->evaluate($profile, [], [], [$this->position(23, 4)], [$product, $other], [$alias, $ambiguous]);
        $this->assertSame(Compatibility::Unknown, $result->status);
        $this->assertSame('ambiguous_product', $result->requirements[0]['reason']);
    }

    public function test_checks_property_and_product_when_the_same_restriction_matches_both(): void
    {
        $alcohol = new DietaryProperty(['type' => Type::Restriction, 'code' => 'alcohol', 'name' => 'Alkohol']);
        $product = (new Ingredient(['normalized_name' => 'napoj bezalkoholowy']))->forceFill(['id' => 4]);
        $alias = (new IngredientAlias(['normalized_name' => 'alkohol']))->forceFill(['ingredient_id' => 4]);
        $classification = new DietaryPropertyClassification(Type::Restriction, 'alcohol', PropertyStatus::Absent, []);
        $result = $this->evaluator()->evaluate(
            new UserProfile(['food_restrictions' => ['alkohol']]),
            [$alcohol], ['restriction:alcohol' => $classification], [$this->position(21, 4)], [$product], [$alias],
        );

        $this->assertSame(Compatibility::Incompatible, $result->status);
        $this->assertSame(['confirmed_absence', 'restricted_product_present'], array_column($result->requirements, 'reason'));
        $this->assertSame([21], $result->requirements[1]['recipeIngredientIds']);
    }

    public function test_exact_restriction_code_takes_precedence_over_a_product_alias(): void
    {
        $alcohol = new DietaryProperty(['type' => Type::Restriction, 'code' => 'alcohol', 'name' => 'Alkohol']);
        $product = (new Ingredient(['normalized_name' => 'napoj bezalkoholowy']))->forceFill(['id' => 4]);
        $alias = (new IngredientAlias(['normalized_name' => 'alcohol']))->forceFill(['ingredient_id' => 4]);
        $classification = new DietaryPropertyClassification(Type::Restriction, 'alcohol', PropertyStatus::Absent, []);
        $result = $this->evaluator()->evaluate(
            new UserProfile(['food_restrictions' => ['alcohol']]),
            [$alcohol], ['restriction:alcohol' => $classification], [$this->position(21, 4)], [$product], [$alias],
        );

        $this->assertSame(Compatibility::Compatible, $result->status);
        $this->assertCount(1, $result->requirements);
        $this->assertSame($classification, $result->requirements[0]['classification']);
    }

    public function test_explicit_product_id_is_confirmed_by_a_recipe_position_without_a_candidate(): void
    {
        $profile = new UserProfile(['food_restrictions' => ['ingredient:4']]);
        $result = $this->evaluator()->evaluate($profile, [], [], [$this->position(21, 4)]);

        $this->assertSame(Compatibility::Incompatible, $result->status);
        $this->assertSame('restricted_product_present', $result->requirements[0]['reason']);
        $this->assertSame(4, $result->requirements[0]['productId']);
        $this->assertSame([21], $result->requirements[0]['recipeIngredientIds']);
        $this->assertSame(Compatibility::Unknown, $this->evaluator()->evaluate($profile, [], [], [$this->position(22, 5)])->status);
    }

    public function test_uses_existing_recipe_classification_and_retains_unresolved_evidence(): void
    {
        $vegan = (new DietaryProperty(['type' => Type::Diet, 'code' => 'vegan', 'name' => 'Wegańska']))->forceFill(['id' => 1]);
        $positions = [$this->position(22, null)];
        $classification = (new RecipeDietaryClassifier(new IngredientDietaryClassifier))->classify([$vegan], $positions, []);
        $profile = new UserProfile(['diet_type' => 'vegan']);
        $result = $this->evaluator()->evaluate($profile, [$vegan], $classification, $positions);
        $this->assertSame(Compatibility::Unknown, $result->status);
        $this->assertSame('missing_ingredient', $result->requirements[0]['classification']->reasons[0]->kind);
        $this->assertSame([22], $result->requirements[0]['recipeIngredientIds']);
    }

    public function test_soft_preferences_are_reported_without_affecting_compatibility(): void
    {
        $profile = new UserProfile(['diet_type' => 'flexitarian', 'food_preferences' => ['spicy', 'własny wpis', 'quick']]);
        $classification = ['diet:vegetarian' => new DietaryPropertyClassification(Type::Diet, 'vegetarian', PropertyStatus::Absent, [])];
        $result = $this->evaluator()->evaluate($profile, [], $classification, [], preferenceFacts: ['spicy' => false, 'quick' => true]);
        $this->assertSame(Compatibility::Compatible, $result->status);
        $this->assertSame([], $result->requirements);
        $this->assertSame([false, false, null, true], array_column($result->preferences, 'fulfilled'));

        $profile->diet_type = 'omnivore';
        $result = $this->evaluator()->evaluate($profile, [], $classification, []);
        $this->assertSame(Compatibility::Compatible, $result->status);
        $this->assertSame(['spicy', 'własny wpis', 'quick'], array_column($result->preferences, 'value'));
    }

    public function test_all_restrictive_diets_are_hard_requirements(): void
    {
        foreach (['vegan', 'vegetarian', 'pescatarian'] as $diet) {
            $profile = new UserProfile(['diet_type' => $diet]);
            foreach ([PropertyStatus::Present->value => Compatibility::Compatible, PropertyStatus::Absent->value => Compatibility::Incompatible] as $status => $expected) {
                $classification = ['diet:'.$diet => new DietaryPropertyClassification(Type::Diet, $diet, PropertyStatus::from($status), [])];
                $this->assertSame($expected, $this->evaluator()->evaluate($profile, [], $classification, [])->status);
            }
        }
    }

    private function evaluator(): RecipeCompatibilityEvaluator
    {
        return new RecipeCompatibilityEvaluator(new IngredientNameNormalizer);
    }

    private function position(int $id, ?int $product): RecipeIngredient
    {
        return (new RecipeIngredient(['ingredient_id' => $product, 'source_ingredient_name' => 'fasola jas']))->forceFill(['id' => $id]);
    }
}

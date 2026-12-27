<?php

namespace Tests\Unit\Services\Dietary;

use App\Enums\DietaryPropertyStatus as Status;
use App\Enums\DietaryPropertyType as Type;
use App\Models\DietaryProperty;
use App\Models\IngredientDietaryProperty;
use App\Models\RecipeIngredient;
use App\Services\Dietary\IngredientDietaryClassifier;
use App\Services\Dietary\RecipeDietaryClassifier;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class RecipeDietaryClassifierTest extends TestCase
{
    #[DataProvider('aggregationRules')]
    public function test_aggregates_each_type_without_losing_lower_priority_evidence(
        Type $type,
        array $statuses,
        Status $expected,
        array $decisiveIds,
    ): void {
        $property = (new DietaryProperty)->forceFill(['id' => 1, 'type' => $type, 'code' => 'example']);
        $ingredients = [];
        $assignments = [];
        foreach (array_values($statuses) as $index => $status) {
            $id = $index + 1;
            $ingredients[] = (new RecipeIngredient)->forceFill(['id' => $id, 'ingredient_id' => $id]);
            $assignments[$id] = [(new IngredientDietaryProperty)->forceFill([
                'dietary_property_id' => $property->id,
                'status' => $status,
                'source' => 'label:'.$id,
            ])];
        }

        $classifier = new RecipeDietaryClassifier(new IngredientDietaryClassifier);
        $result = $classifier->classify([$property], $ingredients, $assignments)[$type->value.':example'];

        $this->assertSame($expected, $result->status);
        $this->assertSame($decisiveIds, $result->decisiveRecipeIngredientIds);
        $this->assertSame($statuses, array_column($result->reasons, 'status'));
        $this->assertSame(range(1, count($statuses)), array_column($result->reasons, 'recipeIngredientId'));
        $this->assertEquals($result, $classifier->classify([$property], array_reverse($ingredients), $assignments)[$type->value.':example']);
    }

    public static function aggregationRules(): array
    {
        return [
            'diet absence before unknown' => [Type::Diet, [Status::Present, Status::Unknown, Status::Absent], Status::Absent, [3]],
            'diet unknown before presence' => [Type::Diet, [Status::Present, Status::Unknown], Status::Unknown, [2]],
            'diet all present' => [Type::Diet, [Status::Present, Status::Present], Status::Present, [1, 2]],
            'allergen presence before possible and unknown' => [Type::Allergen, [Status::MayContain, Status::Unknown, Status::Present], Status::Present, [3]],
            'allergen possible before unknown' => [Type::Allergen, [Status::Absent, Status::Unknown, Status::MayContain], Status::MayContain, [3]],
            'allergen unknown before absence' => [Type::Allergen, [Status::Absent, Status::Unknown], Status::Unknown, [2]],
            'allergen all absent' => [Type::Allergen, [Status::Absent, Status::Absent], Status::Absent, [1, 2]],
            'intolerance presence before possible' => [Type::Intolerance, [Status::MayContain, Status::Present], Status::Present, [2]],
            'intolerance possible before unknown' => [Type::Intolerance, [Status::Unknown, Status::MayContain], Status::MayContain, [2]],
            'intolerance unknown before absence' => [Type::Intolerance, [Status::Absent, Status::Unknown], Status::Unknown, [2]],
            'intolerance all absent' => [Type::Intolerance, [Status::Absent, Status::Absent], Status::Absent, [1, 2]],
            'restriction presence before unknown' => [Type::Restriction, [Status::Absent, Status::Unknown, Status::Present], Status::Present, [3]],
            'restriction unknown before absence' => [Type::Restriction, [Status::Absent, Status::Unknown], Status::Unknown, [2]],
            'restriction all absent' => [Type::Restriction, [Status::Absent, Status::Absent], Status::Absent, [1, 2]],
        ];
    }

    public function test_empty_recipe_is_unknown_for_every_property(): void
    {
        $properties = [
            (new DietaryProperty)->forceFill(['id' => 1, 'type' => Type::Diet, 'code' => 'vegan']),
            (new DietaryProperty)->forceFill(['id' => 2, 'type' => Type::Allergen, 'code' => 'milk']),
            (new DietaryProperty)->forceFill(['id' => 3, 'type' => Type::Intolerance, 'code' => 'lactose']),
            (new DietaryProperty)->forceFill(['id' => 4, 'type' => Type::Restriction, 'code' => 'pork']),
        ];
        $results = (new RecipeDietaryClassifier(new IngredientDietaryClassifier))->classify($properties, [], []);

        $this->assertCount(4, $results);
        foreach ($results as $result) {
            $this->assertSame(Status::Unknown, $result->status);
            $this->assertSame([], $result->decisiveRecipeIngredientIds);
            $this->assertSame('no_ingredients', $result->reasons[0]->kind);
            $this->assertNull($result->reasons[0]->recipeIngredientId);
        }
    }

    public function test_recipe_keeps_repeated_positions_and_ignores_names_and_scaled_quantities(): void
    {
        $milk = (new DietaryProperty)->forceFill(['id' => 1, 'type' => Type::Allergen, 'code' => 'milk']);
        $assignment = (new IngredientDietaryProperty)->forceFill([
            'dietary_property_id' => 1,
            'status' => Status::MayContain,
            'source' => 'label:mix',
        ]);
        $positions = [
            (new RecipeIngredient)->forceFill(['id' => 11, 'ingredient_id' => 1, 'quantity' => '0.000001']),
            (new RecipeIngredient)->forceFill(['id' => 12, 'ingredient_id' => 1, 'source_ingredient_name' => 'Milk-free']),
            (new RecipeIngredient)->forceFill(['id' => 13, 'ingredient_id' => null, 'source_ingredient_name' => 'Milk']),
            (new RecipeIngredient)->forceFill(['id' => 14, 'ingredient_id' => 2]),
        ];
        $classifier = new RecipeDietaryClassifier(new IngredientDietaryClassifier);
        $assignments = static function () use ($assignment): iterable {
            yield $assignment;
        };
        $original = $classifier->classify([$milk], $positions, [1 => $assignments()])['allergen:milk'];

        $this->assertSame(Status::MayContain, $original->status);
        $this->assertSame([11, 12], $original->decisiveRecipeIngredientIds);
        $this->assertSame(['direct', 'direct', 'missing_ingredient', 'missing_assessment'], array_column($original->reasons, 'kind'));
        $positions[0]->quantity = '0.000004';
        $this->assertEquals($original, $classifier->classify([$milk], array_reverse($positions), [1 => $assignments()])['allergen:milk']);

        $positions[0]->ingredient_id = 2;
        $revised = clone $assignment;
        $revised->fill(['status' => Status::Absent, 'source' => 'label:revised']);
        $updated = $classifier->classify([$milk], $positions, [1 => [$revised]])['allergen:milk'];
        $this->assertSame(Status::Unknown, $updated->status);
        $this->assertSame([11, 13, 14], $updated->decisiveRecipeIngredientIds);
        $this->assertSame('label:revised', $updated->reasons[1]->source);
    }

    public function test_recipe_links_diet_conflicts_to_the_position_even_when_another_position_decides_the_status(): void
    {
        $vegan = (new DietaryProperty)->forceFill(['id' => 1, 'type' => Type::Diet, 'code' => 'vegan']);
        $vegetarian = (new DietaryProperty)->forceFill(['id' => 2, 'type' => Type::Diet, 'code' => 'vegetarian']);
        $first = (new RecipeIngredient)->forceFill(['id' => 21, 'ingredient_id' => 1]);
        $second = (new RecipeIngredient)->forceFill(['id' => 31, 'ingredient_id' => 2]);
        $result = (new RecipeDietaryClassifier(new IngredientDietaryClassifier))->classify(
            [$vegan, $vegetarian],
            [$first, $second],
            [
                1 => [
                    new IngredientDietaryProperty(['status' => Status::Present, 'source' => 'label:vegan'])->forceFill(['dietary_property_id' => 1]),
                    new IngredientDietaryProperty(['status' => Status::Absent, 'source' => 'review:vegetarian'])->forceFill(['dietary_property_id' => 2]),
                ],
                2 => [new IngredientDietaryProperty(['status' => Status::Absent, 'source' => 'label:other'])->forceFill(['dietary_property_id' => 1])],
            ],
        )['diet:vegan'];

        $this->assertSame(Status::Absent, $result->status);
        $this->assertSame([31], $result->decisiveRecipeIngredientIds);
        $conflicts = array_filter($result->reasons, static fn ($reason) => $reason->kind === 'conflicting_diet_evidence');
        $this->assertSame([21, 21], array_column($conflicts, 'recipeIngredientId'));
        $this->assertSame(['label:vegan', 'review:vegetarian'], array_column($conflicts, 'source'));
    }
}

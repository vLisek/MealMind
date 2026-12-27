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
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

class IngredientDietaryClassifierTest extends TestCase
{
    #[DataProvider('productEvidence')]
    public function test_interprets_assignments_and_keeps_source_identity(?Status $status, ?string $source, Status $expected, string $kind): void
    {
        $property = $this->property(1, Type::Allergen, 'milk');
        $assignments = $status === null ? [] : [$this->assignment($property, $status, $source)];
        $result = (new IngredientDietaryClassifier)->classify([$property], $assignments)['allergen:milk'];

        $this->assertSame(Type::Allergen, $result->type);
        $this->assertSame('milk', $result->code);
        $this->assertSame($expected, $result->status);
        $this->assertCount(1, $result->reasons);
        $this->assertSame($kind, $result->reasons[0]->kind);
        $this->assertSame($kind === 'missing_source' ? null : $source, $result->reasons[0]->source);
    }

    public static function productEvidence(): array
    {
        return [
            'confirmed presence' => [Status::Present, 'label:one', Status::Present, 'direct'],
            'confirmed absence' => [Status::Absent, 'label:two', Status::Absent, 'direct'],
            'possible presence' => [Status::MayContain, 'label:three', Status::MayContain, 'direct'],
            'no assignment' => [null, null, Status::Unknown, 'missing_assessment'],
            'explicit unknown' => [Status::Unknown, null, Status::Unknown, 'unknown_assessment'],
            'invalidation' => [Status::Unknown, 'review:expired-label', Status::Unknown, 'unknown_assessment'],
            'legacy presence' => [Status::Present, null, Status::Unknown, 'missing_source'],
            'legacy absence' => [Status::Absent, null, Status::Unknown, 'missing_source'],
            'invalid legacy reference' => [Status::MayContain, "\u{00A0}", Status::Unknown, 'missing_source'],
        ];
    }

    #[DataProvider('dietImplications')]
    public function test_infers_only_valid_diet_implications(string $origin, Status $status, array $expected): void
    {
        $diets = $this->diets();
        $result = (new IngredientDietaryClassifier)->classify(array_reverse($diets), [$this->assignment($diets[$origin], $status, 'label:diet')]);

        foreach (array_combine(array_keys($diets), $expected) as $code => $expectedStatus) {
            $classification = $result['diet:'.$code];
            $this->assertSame($expectedStatus, $classification->status, $code);
            if ($expectedStatus !== Status::Unknown) {
                $this->assertSame($origin === $code ? 'direct' : 'inferred', $classification->reasons[0]->kind);
                $this->assertSame($origin, $classification->reasons[0]->propertyCode);
                $this->assertSame('label:diet', $classification->reasons[0]->source);
            }
        }
    }

    public static function dietImplications(): array
    {
        return [
            'vegan present' => ['vegan', Status::Present, [Status::Present, Status::Present, Status::Present]],
            'vegetarian present' => ['vegetarian', Status::Present, [Status::Unknown, Status::Present, Status::Present]],
            'pescatarian present' => ['pescatarian', Status::Present, [Status::Unknown, Status::Unknown, Status::Present]],
            'vegan absent' => ['vegan', Status::Absent, [Status::Absent, Status::Unknown, Status::Unknown]],
            'vegetarian absent' => ['vegetarian', Status::Absent, [Status::Absent, Status::Absent, Status::Unknown]],
            'pescatarian absent' => ['pescatarian', Status::Absent, [Status::Absent, Status::Absent, Status::Absent]],
            'unknown cannot imply compatibility' => ['vegan', Status::Unknown, [Status::Unknown, Status::Unknown, Status::Unknown]],
        ];
    }

    public function test_conflicting_diets_report_both_sources_and_cannot_support_a_confirmation(): void
    {
        $diets = $this->diets();
        $assignments = [
            $this->assignment($diets['vegan'], Status::Present, 'label:vegan'),
            $this->assignment($diets['vegetarian'], Status::Absent, 'review:vegetarian'),
        ];
        $classifier = new IngredientDietaryClassifier;
        $result = $classifier->classify($diets, $assignments);
        foreach ($result as $classification) {
            $this->assertSame(Status::Unknown, $classification->status);
            $conflicts = array_filter($classification->reasons, static fn ($reason) => $reason->kind === 'conflicting_diet_evidence');
            $this->assertSame(['label:vegan', 'review:vegetarian'], array_values(array_column($conflicts, 'source')));
        }
        $this->assertSame(['direct', 'inferred'], array_slice(array_column($result['diet:vegan']->reasons, 'kind'), 0, 2));
        $this->assertEquals($result, $classifier->classify(array_reverse($diets), array_reverse($assignments)));

        $assignments[] = $this->assignment($diets['pescatarian'], Status::Present, 'label:pescatarian');
        $independent = $classifier->classify($diets, $assignments)['diet:pescatarian'];
        $this->assertSame(Status::Present, $independent->status);
        $this->assertContains('conflicting_diet_evidence', array_column($independent->reasons, 'kind'));
    }

    #[TestWith(['pork'])]
    #[TestWith(['beef'])]
    public function test_confirmed_meat_conflicts_with_vegan_evidence_for_product_and_recipe(string $code): void
    {
        $diets = $this->diets();
        $meat = $this->property(4, Type::Restriction, $code);
        $properties = [...array_values($diets), $meat];
        $vegan = $this->assignment($diets['vegan'], Status::Present, 'label:vegan');
        $confirmedMeat = $this->assignment($meat, Status::Present, 'label:'.$code);
        $classifier = new IngredientDietaryClassifier;
        $recipe = new RecipeDietaryClassifier($classifier);
        $position = (new RecipeIngredient)->forceFill(['id' => 17, 'ingredient_id' => 1]);
        $confirmed = $classifier->classify($properties, [$confirmedMeat]);
        $conflicting = $classifier->classify($properties, [$confirmedMeat, $vegan]);
        $aggregated = $recipe->classify($properties, [$position], [1 => [$confirmedMeat, $vegan]]);
        $unverified = $classifier->classify($properties, [$this->assignment($meat, Status::Present, null), $vegan]);

        foreach (array_keys($diets) as $diet) {
            $key = 'diet:'.$diet;
            $this->assertSame(Status::Absent, $confirmed[$key]->status);
            $this->assertSame(Status::Unknown, $conflicting[$key]->status);
            $this->assertSame(Status::Unknown, $aggregated[$key]->status);
            $this->assertSame([17], $aggregated[$key]->decisiveRecipeIngredientIds);
            $conflicts = array_filter($aggregated[$key]->reasons, static fn ($reason) => $reason->kind === 'conflicting_diet_evidence');
            $this->assertSame(['label:'.$code, 'label:vegan'], array_column($conflicts, 'source'));
            $this->assertSame(Status::Present, $unverified[$key]->status);
        }
        $this->assertSame(Status::Present, $aggregated['restriction:'.$code]->status);
    }

    public function test_partial_composite_data_and_identical_codes_of_different_types_are_independent(): void
    {
        $allergen = $this->property(1, Type::Allergen, 'gluten');
        $intolerance = $this->property(2, Type::Intolerance, 'gluten');
        $restriction = $this->property(3, Type::Restriction, 'alcohol');
        $result = (new IngredientDietaryClassifier)->classify(
            [$allergen, $intolerance, $restriction],
            [$this->assignment($intolerance, Status::MayContain, 'label:composite')],
        );

        $this->assertSame(Status::Unknown, $result['allergen:gluten']->status);
        $this->assertSame(Status::MayContain, $result['intolerance:gluten']->status);
        $this->assertSame(Status::Unknown, $result['restriction:alcohol']->status);
    }

    public function test_omnivore_and_flexitarian_are_not_binary_product_restrictions(): void
    {
        $omnivore = $this->property(1, Type::Diet, 'omnivore');
        $flexitarian = $this->property(2, Type::Diet, 'flexitarian');
        $result = (new IngredientDietaryClassifier)->classify(
            [$omnivore, $flexitarian],
            [$this->assignment($omnivore, Status::Absent, 'legacy:diet'), $this->assignment($flexitarian, Status::Absent, 'legacy:diet')],
        );

        $this->assertSame(Status::Unknown, $result['diet:omnivore']->status);
        $this->assertSame('unrestricted_diet', $result['diet:omnivore']->reasons[0]->kind);
        $this->assertSame(Status::Unknown, $result['diet:flexitarian']->status);
        $this->assertSame('soft_preference', $result['diet:flexitarian']->reasons[0]->kind);
    }

    /** @return array<string, DietaryProperty> */
    private function diets(): array
    {
        return [
            'vegan' => $this->property(1, Type::Diet, 'vegan'),
            'vegetarian' => $this->property(2, Type::Diet, 'vegetarian'),
            'pescatarian' => $this->property(3, Type::Diet, 'pescatarian'),
        ];
    }

    private function property(int $id, Type $type, string $code): DietaryProperty
    {
        return (new DietaryProperty)->forceFill(['id' => $id, 'type' => $type, 'code' => $code]);
    }

    private function assignment(DietaryProperty $property, Status $status, ?string $source): IngredientDietaryProperty
    {
        return (new IngredientDietaryProperty)->forceFill([
            'dietary_property_id' => $property->id,
            'status' => $status,
            'source' => $source,
        ]);
    }
}

<?php

namespace Tests\Unit\Services\Dietary;

use App\Enums\DietaryPropertyStatus as Status;
use App\Enums\DietaryPropertyType;
use App\Enums\RecipeCompatibilityStatus;
use App\Http\Resources\RecipeDietaryResource;
use App\Services\Dietary\DietaryClassificationReason;
use App\Services\Dietary\DietaryPropertyClassification;
use App\Services\Dietary\RecipeCompatibility;
use Illuminate\Http\Request;
use PHPUnit\Framework\TestCase;

class RecipeDietaryResourceTest extends TestCase
{
    public function test_both_representations_keep_decisive_positions_and_unresolved_reasons(): void
    {
        $classification = new DietaryPropertyClassification(DietaryPropertyType::Allergen, 'milk', Status::MayContain, [
            new DietaryClassificationReason('direct', Status::MayContain, 'milk', 'label:one', 5),
            new DietaryClassificationReason('missing_ingredient', Status::Unknown, 'milk', recipeIngredientId: 7),
        ], [5]);

        $request = Request::create('/');
        $general = (new RecipeDietaryResource(12, ['allergen:milk' => $classification]))->toArray($request);
        $personal = (new RecipeDietaryResource(12, new RecipeCompatibility(RecipeCompatibilityStatus::Incompatible, [[
            'field' => 'allergies',
            'value' => 'mleko',
            'status' => RecipeCompatibilityStatus::Incompatible,
            'reason' => 'potential_presence',
            'classification' => $classification,
            'productId' => null,
            'recipeIngredientIds' => [5],
        ]], [['field' => 'food_preferences', 'value' => 'quick', 'fulfilled' => null]])))->toArray($request);

        $this->assertSame(['recipe_id', 'properties'], array_keys($general));
        $this->assertSame(12, $general['recipe_id']);
        $this->assertTrue($general['properties'][0]['incomplete']);
        $this->assertSame(7, $general['properties'][0]['reasons'][1]['recipe_ingredient_id']);
        $this->assertSame('incompatible', $personal['status']);
        $this->assertSame('potential_presence', $personal['requirements'][0]['reason']);
        $this->assertSame([5], $personal['requirements'][0]['recipe_ingredient_ids']);
        $this->assertSame($general['properties'][0], $personal['requirements'][0]['classification']);
        $this->assertNull($personal['preferences'][0]['fulfilled']);
    }
}

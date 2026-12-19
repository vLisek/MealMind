<?php

namespace App\Http\Resources;

use App\Services\Recipes\NutritionBreakdown;
use App\Services\Recipes\RecipeNutrition;
use Brick\Math\RoundingMode;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class RecipeNutritionResource extends JsonResource
{
    public function __construct(private readonly RecipeNutrition $nutrition)
    {
        parent::__construct($nutrition);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'recipe_id' => $this->nutrition->recipeId,
            'base_servings' => $this->nutrition->baseServings,
            'target_servings' => $this->nutrition->targetServings,
            'total' => $this->breakdown($this->nutrition->total),
            'per_serving' => $this->breakdown($this->nutrition->perServing),
            'for_target_servings' => $this->breakdown($this->nutrition->forTargetServings),
            'status' => $this->nutrition->status()->value,
            'issues' => $this->nutrition->issues,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function breakdown(NutritionBreakdown $breakdown): array
    {
        $data = ['status' => $breakdown->status->value];

        foreach ($breakdown->nutrients as $field => $nutrient) {
            $value = $nutrient['value'];
            $data[$field] = [
                'value' => $value === null ? null : (string) $value->toScale(4, RoundingMode::HalfUp),
                'status' => $nutrient['status']->value,
            ];
        }

        return $data;
    }
}

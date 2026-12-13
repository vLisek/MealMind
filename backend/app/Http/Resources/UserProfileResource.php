<?php

namespace App\Http\Resources;

use App\Models\UserProfile;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin UserProfile
 */
class UserProfileResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'diet_type' => $this->diet_type,
            'allergies' => array_values($this->allergies ?? []),
            'intolerances' => array_values($this->intolerances ?? []),
            'food_preferences' => array_values($this->food_preferences ?? []),
            'food_restrictions' => array_values($this->food_restrictions ?? []),
            'nutrition_goal' => $this->nutrition_goal,
            'daily_calorie_target' => $this->daily_calorie_target,
            'protein_target_g' => $this->formatMacroTarget($this->protein_target_g),
            'carbohydrate_target_g' => $this->formatMacroTarget($this->carbohydrate_target_g),
            'fat_target_g' => $this->formatMacroTarget($this->fat_target_g),
            'created_at' => $this->created_at?->utc()->toIso8601ZuluString(),
            'updated_at' => $this->updated_at?->utc()->toIso8601ZuluString(),
        ];
    }

    private function formatMacroTarget(mixed $value): int|float|null
    {
        if ($value === null) {
            return null;
        }

        $numeric = round((float) $value, 2);

        if (fmod($numeric, 1.0) === 0.0) {
            return (int) $numeric;
        }

        return $numeric;
    }
}

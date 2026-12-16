<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;

class IngredientDetailResource extends IngredientResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return parent::toArray($request) + [
            'description' => $this->description,
            'density_g_per_ml' => $this->density_g_per_ml,
            'created_at' => $this->created_at?->utc()->toIso8601ZuluString(),
            'updated_at' => $this->updated_at?->utc()->toIso8601ZuluString(),
        ];
    }
}

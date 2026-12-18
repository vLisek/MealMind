<?php

namespace App\Http\Resources;

use App\Models\RecipeImage;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Exposes safe image metadata and the authorized API endpoint path — never the
 * internal storage disk or filesystem path.
 *
 * @mixin RecipeImage
 */
class RecipeImageResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'url' => "/api/recipes/{$this->recipe_id}/image",
            'mime_type' => $this->mime_type,
            'size_bytes' => $this->size_bytes,
            'width' => $this->width,
            'height' => $this->height,
            'updated_at' => $this->updated_at?->utc()->toIso8601ZuluString(),
        ];
    }
}

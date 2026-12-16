<?php

namespace App\Http\Resources;

use App\Models\IngredientSource;
use Illuminate\Http\Request;

/**
 * Detail view for administrators, with the metadata of external sources.
 */
class AdminIngredientDetailResource extends IngredientDetailResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return parent::toArray($request) + [
            'sources' => $this->sources
                ->sortBy('id')
                ->map(fn (IngredientSource $source): array => [
                    'source' => $source->source,
                    'external_id' => $source->external_id,
                    'source_name' => $source->source_name,
                    'source_version' => $source->source_version,
                    'source_updated_at' => $source->source_updated_at?->utc()->toIso8601ZuluString(),
                    'imported_at' => $source->imported_at?->utc()->toIso8601ZuluString(),
                ])
                ->values()
                ->all(),
        ];
    }
}

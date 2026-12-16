<?php

namespace App\Services\Ingredients\Usda;

use App\Models\Ingredient;
use App\Models\IngredientNutrition;
use App\Models\IngredientSource;
use Illuminate\Support\Facades\DB;

/**
 * Writes one record into the catalog. A product is identified only by
 * (source, external_id); names are never used for matching.
 *
 * Lock order, shared with manual edits of the catalog: the `ingredients` row
 * first, then its source and nutrition rows.
 */
final class UsdaCatalogWriter
{
    public const SOURCE = 'usda_fdc';

    /**
     * @param  array<string, string>  $releaseOrder  source_version => YYYY-MM of every supported release
     */
    public function write(UsdaRecord $record, string $version, array $releaseOrder, bool $dryRun): ImportOutcome
    {
        if ($dryRun) {
            return $this->apply($record, $version, $releaseOrder, true);
        }

        return DB::transaction(fn (): ImportOutcome => $this->apply($record, $version, $releaseOrder, false));
    }

    /**
     * @param  array<string, string>  $releaseOrder
     */
    private function apply(UsdaRecord $record, string $version, array $releaseOrder, bool $dryRun): ImportOutcome
    {
        [$ingredient, $source] = $this->find($record->externalId, ! $dryRun);

        if ($ingredient === null || $source === null) {
            if (! $dryRun) {
                $this->create($record, $version);
            }

            return new ImportOutcome(ImportOutcome::CREATED);
        }

        // A stored version that is newer, or that cannot be ordered at all,
        // is never replaced.
        $stored = $source->source_version;

        if ($stored !== null && $stored !== $version
            && (! isset($releaseOrder[$stored]) || $releaseOrder[$stored] > $releaseOrder[$version])) {
            return new ImportOutcome(ImportOutcome::SKIPPED);
        }

        $nutrition = IngredientNutrition::query()
            ->where('ingredient_id', $ingredient->id)
            ->when(! $dryRun, fn ($query) => $query->lockForUpdate())
            ->first();

        // Nutrition is refreshed only while it still comes from this very record.
        $manualProtected = $nutrition !== null
            && ($nutrition->source !== self::SOURCE || $nutrition->ingredient_source_id !== $source->id);

        $nutritionChanged = false;

        if (! $manualProtected) {
            $nutrition ??= $this->newNutrition($ingredient->id, $source->id);
            $nutrition->fill($record->nutrition);
            $nutritionChanged = ! $nutrition->exists || $nutrition->isDirty();
        }

        $source->fill(['source_name' => $record->name, 'source_version' => $version]);
        $changed = $nutritionChanged || $source->isDirty();

        if ($changed && ! $dryRun) {
            $source->imported_at = now();
            $source->save();

            if ($nutritionChanged) {
                $nutrition->save();
                $ingredient->touch();
            }
        }

        return new ImportOutcome($changed ? ImportOutcome::UPDATED : ImportOutcome::UNCHANGED, $manualProtected);
    }

    /**
     * @return array{Ingredient|null, IngredientSource|null}
     */
    private function find(string $externalId, bool $lock): array
    {
        $query = IngredientSource::query()
            ->where('source', self::SOURCE)
            ->where('external_id', $externalId);

        $ingredientId = (clone $query)->value('ingredient_id');

        if ($ingredientId === null) {
            return [null, null];
        }

        $ingredient = Ingredient::query()
            ->when($lock, fn ($builder) => $builder->lockForUpdate())
            ->find($ingredientId);

        // Read again under the product lock: it may have been deleted meanwhile.
        $source = $ingredient === null
            ? null
            : $query->when($lock, fn ($builder) => $builder->lockForUpdate())->first();

        return [$ingredient, $source];
    }

    private function create(UsdaRecord $record, string $version): void
    {
        $ingredient = Ingredient::query()->create([
            'name' => $record->name,
            'normalized_name' => $record->normalizedName,
        ]);

        $source = new IngredientSource([
            'source_name' => $record->name,
            'source_version' => $version,
            'imported_at' => now(),
        ]);
        $source->ingredient_id = $ingredient->id;
        $source->source = self::SOURCE;
        $source->external_id = $record->externalId;
        $source->save();

        $this->newNutrition($ingredient->id, $source->id)->fill($record->nutrition)->save();
    }

    private function newNutrition(int $ingredientId, int $sourceId): IngredientNutrition
    {
        $nutrition = new IngredientNutrition;
        $nutrition->ingredient_id = $ingredientId;
        $nutrition->source = self::SOURCE;
        $nutrition->ingredient_source_id = $sourceId;

        return $nutrition;
    }
}

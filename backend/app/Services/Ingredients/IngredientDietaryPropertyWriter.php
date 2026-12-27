<?php

namespace App\Services\Ingredients;

use App\Enums\DietaryPropertyStatus;
use App\Enums\DietaryPropertyType;
use App\Models\DietaryProperty;
use App\Models\Ingredient;
use App\Models\IngredientDietaryProperty;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

final class IngredientDietaryPropertyWriter
{
    private const ROW_VERSION = "(xmin::text || ':' || ctid::text)";

    /**
     * Records an assessment from an identified source, such as a label or review reference.
     * Conflicting documented statuses require review because source identifiers have no rank.
     */
    public function write(
        int $ingredientId,
        int $propertyId,
        DietaryPropertyStatus $status,
        ?string $source = null,
        ?string $notes = null,
    ): IngredientDietaryProperty {
        if ($source === null && $status !== DietaryPropertyStatus::Unknown) {
            throw new InvalidArgumentException('A source identifier is required for a documented assessment.');
        }
        $source = $source === null ? null : $this->validatedSource($source);

        return DB::transaction(function () use ($ingredientId, $propertyId, $status, $source, $notes): IngredientDietaryProperty {
            $ingredient = $this->lockProductAndValidateType($ingredientId, $propertyId, $status);

            $assignment = $ingredient->dietaryProperties()->where('dietary_property_id', $propertyId);
            $record = $assignment->lockForUpdate()->first();
            if ($record === null) {
                // A direct insert can win after the SELECT. Read the winner and apply the same conflict rules.
                $now = now();
                $created = DB::table('ingredient_dietary_properties')->insertOrIgnore([
                    'ingredient_id' => $ingredientId,
                    'dietary_property_id' => $propertyId,
                    'status' => $status->value,
                    'source' => $source,
                    'notes' => $notes,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
                $record = $assignment->firstOrFail();
                if ($created === 1) {
                    return $record;
                }
            }

            if ($status === DietaryPropertyStatus::Unknown
                && ($record->status !== DietaryPropertyStatus::Unknown || $record->source !== null)) {
                return $record;
            }

            if ($status !== DietaryPropertyStatus::Unknown && $record->status === DietaryPropertyStatus::Unknown
                && DB::table('ingredient_dietary_property_corrections')->where('assessment_id', $record->id)
                    ->where('previous_assessment->status', '<>', DietaryPropertyStatus::Unknown->value)
                    ->where('corrected_assessment->status', DietaryPropertyStatus::Unknown->value)->exists()) {
                throw new DietaryClassificationConflict(
                    $ingredientId, $propertyId, $record->status, $status, $record->source, $source,
                );
            }

            if ($record->effectiveStatus() !== DietaryPropertyStatus::Unknown) {
                if ($record->status !== $status) {
                    throw new DietaryClassificationConflict(
                        $ingredientId, $propertyId, $record->status, $status, $record->source, $source,
                    );
                }

                if (IngredientDietaryProperty::normalizeSource($record->source) !== $source) {
                    return $record;
                }
            }

            if ($record->status === $status) {
                $notes ??= $record->notes;
            }

            $record->fill(['status' => $status, 'source' => $source, 'notes' => $notes]);
            if ($record->isDirty()) {
                $record->save();
            }

            return $record;
        });
    }

    public function readForCorrection(int $assessmentId): IngredientDietaryProperty
    {
        return $this->versionedAssessments()->addSelect([
            'property_version' => DietaryProperty::query()->selectRaw(self::ROW_VERSION)
                ->whereColumn('id', 'ingredient_dietary_properties.dietary_property_id'),
        ])->findOrFail($assessmentId);
    }

    public function correct(
        IngredientDietaryProperty $reviewed,
        DietaryPropertyStatus $status,
        string $source,
        string $reason,
        ?string $notes = null,
    ): IngredientDietaryProperty {
        $source = $this->validatedSource($source);
        $reason = preg_replace('/\A[\p{Z}\s]+|[\p{Z}\s]+\z/u', '', $reason);
        if ($reason === null || $reason === '' || str_contains($reason, "\0")) {
            throw new InvalidArgumentException('A nonblank correction reason is required.');
        }

        $version = $reviewed->getRawOriginal('correction_version');
        $propertyVersion = $reviewed->getRawOriginal('property_version');
        if ($version === null || $propertyVersion === null) {
            throw new InvalidArgumentException('Read the assessment for correction before making a decision.');
        }

        return DB::transaction(function () use ($reviewed, $status, $source, $reason, $notes, $version, $propertyVersion): IngredientDietaryProperty {
            $ingredientId = (int) $reviewed->getRawOriginal('ingredient_id');
            $propertyId = (int) $reviewed->getRawOriginal('dietary_property_id');
            $this->lockProductAndValidateType($ingredientId, $propertyId, $status, $propertyVersion);

            $record = $this->versionedAssessments()->lockForUpdate()->find($reviewed->getRawOriginal('id'));
            if ($record === null || $record->correction_version !== $version
                || $record->ingredient_id !== $ingredientId || $record->dietary_property_id !== $propertyId) {
                throw new StaleDietaryAssessment('The reviewed assessment has changed. Read it again before correcting it.');
            }

            $previous = $record->getRawOriginal();
            $record->fill(['status' => $status, 'source' => $source, 'notes' => $notes]);
            if (! $record->isDirty()) {
                return $record;
            }

            $evidence = array_flip(['status', 'source', 'notes']);
            DB::table('ingredient_dietary_property_corrections')->insert([
                'assessment_id' => $record->id,
                'previous_assessment' => json_encode(array_intersect_key($previous, $evidence), JSON_THROW_ON_ERROR),
                'corrected_assessment' => json_encode(array_intersect_key($record->getAttributes(), $evidence), JSON_THROW_ON_ERROR),
                'reason' => $reason,
                'created_at' => now(),
            ]);
            $record->save();

            return $record->refresh();
        });
    }

    /** @return Builder<IngredientDietaryProperty> */
    private function versionedAssessments(): Builder
    {
        // PostgreSQL gives each row version its own transaction/tuple identity, even outside this writer.
        return IngredientDietaryProperty::query()->select('*')
            ->selectRaw(self::ROW_VERSION.' AS correction_version');
    }

    private function lockProductAndValidateType(
        int $ingredientId,
        int $propertyId,
        DietaryPropertyStatus $status,
        ?string $propertyVersion = null,
    ): Ingredient {
        // Serialize service writers while allowing the KEY SHARE lock that direct inserts take for the FK.
        $ingredient = Ingredient::query()->lock('for no key update')->findOrFail($ingredientId);
        $property = DietaryProperty::query()->select('*')->selectRaw(self::ROW_VERSION.' AS property_version')
            ->sharedLock()->findOrFail($propertyId);
        if ($propertyVersion !== null && $propertyVersion !== $property->property_version) {
            throw new StaleDietaryAssessment('The reviewed dietary property has changed. Read the assessment again before correcting it.');
        }
        if ($status === DietaryPropertyStatus::MayContain
            && ! in_array($property->type, [DietaryPropertyType::Allergen, DietaryPropertyType::Intolerance], true)) {
            throw new InvalidArgumentException('May contain is only valid for allergens and intolerance factors.');
        }

        return $ingredient;
    }

    private function validatedSource(string $source): string
    {
        $source = IngredientDietaryProperty::normalizeSource($source);
        if ($source === null) {
            throw new InvalidArgumentException('Source must be a nonblank identifier of up to 255 characters without control characters.');
        }

        return $source;
    }
}

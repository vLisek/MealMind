<?php

namespace App\Services\Dietary;

use App\Enums\DietaryPropertyStatus as Status;
use App\Enums\DietaryPropertyType as Type;
use App\Enums\DietType;
use App\Models\DietaryProperty;
use App\Models\IngredientDietaryProperty;

final class IngredientDietaryClassifier
{
    // Ordered from most to least restrictive. The remaining diets have no binary rule here.
    private const DIET_LEVELS = [
        DietType::Vegan->value => 0,
        DietType::Vegetarian->value => 1,
        DietType::Pescatarian->value => 2,
    ];

    private const MEAT_CODES = ['beef', 'pork'];

    /**
     * @param  iterable<DietaryProperty>  $properties  The dictionary, including all diets used for inference.
     * @param  iterable<IngredientDietaryProperty>  $assignments  Preloaded assignments for one product.
     * @return array<string, DietaryPropertyClassification> Results keyed by type and code.
     */
    public function classify(iterable $properties, iterable $assignments): array
    {
        $byPropertyId = [];
        foreach ($assignments as $assignment) {
            $byPropertyId[$assignment->dietary_property_id] = $assignment;
        }

        $definitions = [];
        $direct = [];
        $diets = [];
        foreach ($properties as $property) {
            $key = $property->type->value.':'.$property->code;
            $definitions[$key] = $property;
            $direct[$key] = $this->directEvidence($property, $byPropertyId[$property->id] ?? null);
            if ($property->type === Type::Diet && isset(self::DIET_LEVELS[$property->code])) {
                $diets[$property->code] = $direct[$key];
            }
        }

        $conflicts = $this->dietConflicts($diets);
        $meatEvidence = [];
        foreach (self::MEAT_CODES as $code) {
            $evidence = $direct['restriction:'.$code] ?? null;
            if ($evidence?->status === Status::Present) {
                $meatEvidence[] = $evidence;
            }
        }
        ksort($definitions, SORT_STRING);
        $result = [];
        foreach ($definitions as $key => $property) {
            if ($property->type === Type::Diet && isset($diets[$property->code])) {
                $result[$key] = $this->classifyDiet($property->code, $diets, $conflicts, $meatEvidence);

                continue;
            }

            $reason = $direct[$key];
            $result[$key] = new DietaryPropertyClassification($property->type, $property->code, $reason->status, [$reason]);
        }

        return $result;
    }

    private function directEvidence(DietaryProperty $property, ?IngredientDietaryProperty $assignment): DietaryClassificationReason
    {
        $code = $property->code;
        if ($property->type === Type::Diet) {
            $kind = match ($code) {
                DietType::Omnivore->value => 'unrestricted_diet',
                DietType::Flexitarian->value => 'soft_preference',
                default => null,
            };
            if ($kind !== null) {
                return new DietaryClassificationReason($kind, Status::Unknown, $code);
            }
        }
        if ($assignment === null) {
            return new DietaryClassificationReason('missing_assessment', Status::Unknown, $code);
        }

        $effective = $assignment->effectiveStatus();
        $source = $assignment->source === null ? null : IngredientDietaryProperty::normalizeSource($assignment->source);
        if ($effective === Status::Unknown) {
            $kind = $assignment->status === Status::Unknown ? 'unknown_assessment' : 'missing_source';

            return new DietaryClassificationReason($kind, $effective, $code, $source);
        }

        return new DietaryClassificationReason('direct', $effective, $code, $source);
    }

    /**
     * @param  array<string, DietaryClassificationReason>  $diets
     * @return array<string, list<string>>
     */
    private function dietConflicts(array $diets): array
    {
        $conflicts = [];
        foreach (self::DIET_LEVELS as $stricter => $strictLevel) {
            if (($diets[$stricter]->status ?? null) !== Status::Present) {
                continue;
            }
            foreach (self::DIET_LEVELS as $looser => $looseLevel) {
                if ($looseLevel > $strictLevel && ($diets[$looser]->status ?? null) === Status::Absent) {
                    $conflicts[$stricter][] = $looser;
                    $conflicts[$looser][] = $stricter;
                }
            }
        }

        return $conflicts;
    }

    /**
     * @param  array<string, DietaryClassificationReason>  $diets
     * @param  array<string, list<string>>  $conflicts
     * @param  list<DietaryClassificationReason>  $meatEvidence
     */
    private function classifyDiet(
        string $code,
        array $diets,
        array $conflicts,
        array $meatEvidence,
    ): DietaryPropertyClassification {
        $reasons = [];
        $opposingCodes = [];
        $statuses = [];
        $hasUncontestedEvidence = false;
        $targetLevel = self::DIET_LEVELS[$code];
        foreach (self::DIET_LEVELS as $origin => $level) {
            $evidence = $diets[$origin] ?? null;
            $applies = match ($evidence?->status) {
                Status::Present => $level <= $targetLevel,
                Status::Absent => $level >= $targetLevel,
                default => false,
            };
            if (! $applies) {
                continue;
            }

            $reasons[] = $origin === $code ? $evidence
                : new DietaryClassificationReason('inferred', $evidence->status, $origin, $evidence->source);
            $statuses[$evidence->status->value] = $evidence->status;

            if (isset($conflicts[$origin]) || ($meatEvidence !== [] && $evidence->status === Status::Present)) {
                $opposingCodes[$origin] = true;
                foreach ($conflicts[$origin] ?? [] as $opponent) {
                    $opposingCodes[$opponent] = true;
                }
            } else {
                $hasUncontestedEvidence = true;
            }
        }

        foreach ($meatEvidence as $meat) {
            $reasons[] = new DietaryClassificationReason('inferred', Status::Absent, $meat->propertyCode, $meat->source);
            if (isset($statuses[Status::Present->value])) {
                $reasons[] = new DietaryClassificationReason('conflicting_diet_evidence', Status::Present, $meat->propertyCode, $meat->source);
            }
            $statuses[Status::Absent->value] = Status::Absent;
            $hasUncontestedEvidence = true;
        }

        $direct = $diets[$code];
        if ($direct->status === Status::Unknown && ($reasons === [] || $direct->kind !== 'missing_assessment')) {
            $reasons[] = $direct;
        }
        foreach (array_keys(self::DIET_LEVELS) as $origin) {
            if (isset($opposingCodes[$origin])) {
                $evidence = $diets[$origin];
                $reasons[] = new DietaryClassificationReason('conflicting_diet_evidence', $evidence->status, $origin, $evidence->source);
            }
        }

        $status = count($statuses) === 1 && $hasUncontestedEvidence ? reset($statuses) : Status::Unknown;

        return new DietaryPropertyClassification(Type::Diet, $code, $status, $reasons);
    }
}

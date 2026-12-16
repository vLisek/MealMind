<?php

namespace App\Services\Ingredients\Usda;

use App\Enums\NutrientField;
use App\Exceptions\Ingredients\InvalidDecimalValue;
use App\Exceptions\Ingredients\UsdaDatasetError;
use App\Services\Ingredients\IngredientNameNormalizer;

/**
 * Maps the dataset to catalog records and validates them. Values are already
 * per 100 g in SR Legacy, so nothing is rescaled.
 */
final class UsdaRecordMapper
{
    public const DATA_TYPE = 'sr_legacy_food';

    private const MAX_NAME_LENGTH = 255;

    public function __construct(
        private readonly IngredientNameNormalizer $normalizer,
    ) {}

    /**
     * The whole dataset is validated before the first record is returned, so a
     * structural error cannot leave a half-finished import behind.
     *
     * @return list<UsdaRecord>
     *
     * @throws UsdaDatasetError
     */
    public function map(UsdaDataset $dataset): array
    {
        $this->assertUnits($dataset);

        [$names, $errors] = $this->readFoods($dataset);
        [$values, $errors] = $this->readNutrients($dataset, $names, $errors);

        $records = [];

        foreach ($names as $fdcId => $name) {
            $nutrition = [];

            foreach (NutrientField::cases() as $field) {
                $nutrition[$field->value] = $values[$fdcId][$field->value] ?? null;
            }

            $error = $errors[$fdcId] ?? null;
            $normalized = $error === null ? $this->normalizer->normalize($name) : '';

            if ($error === null && $normalized === '') {
                $error = 'description: empty';
            }

            if ($error === null && (mb_strlen($name) > self::MAX_NAME_LENGTH || mb_strlen($normalized) > self::MAX_NAME_LENGTH)) {
                $error = 'description: longer than '.self::MAX_NAME_LENGTH.' characters';
            }

            $records[] = new UsdaRecord((string) $fdcId, $name, $normalized, $nutrition, $error);
        }

        return $records;
    }

    private function assertUnits(UsdaDataset $dataset): void
    {
        $units = [];

        foreach ($dataset->rows('nutrient.csv') as $row) {
            $units[$row['id']][$row['unit_name']] = true;
        }

        foreach (NutrientField::cases() as $field) {
            if (array_keys($units[$field->fdcId()] ?? []) !== [$field->fdcUnit()]) {
                throw new UsdaDatasetError(
                    "nutrient.csv: nutrient {$field->fdcId()} must be defined with unit {$field->fdcUnit()}"
                );
            }
        }
    }

    /**
     * @return array{array<int|string, string>, array<int|string, string>} names and errors keyed by fdc_id
     */
    private function readFoods(UsdaDataset $dataset): array
    {
        $names = [];
        $errors = [];

        foreach ($dataset->rows('food.csv') as $line => $row) {
            $fdcId = $row['fdc_id'];

            if (preg_match('/\A[1-9][0-9]{0,18}\z/', $fdcId) !== 1) {
                throw new UsdaDatasetError("food.csv: invalid fdc_id in record {$line}");
            }

            if ($row['data_type'] !== self::DATA_TYPE) {
                throw new UsdaDatasetError('food.csv: the dataset is not SR Legacy (data_type of record '.$line.')');
            }

            $name = $row['description'];

            if (! mb_check_encoding($name, 'UTF-8')) {
                $errors[$fdcId] = 'description: invalid UTF-8';
                $name = '';
            }

            $name = preg_replace('/\A[\s\p{Z}]+|[\s\p{Z}]+\z/u', '', $name);

            // Two different rows for one product must not be resolved by their order.
            if (isset($names[$fdcId]) && $names[$fdcId] !== $name) {
                $errors[$fdcId] = 'food.csv: conflicting rows for the same fdc_id';
            }

            $names[$fdcId] = $name;
        }

        if ($names === []) {
            throw new UsdaDatasetError('food.csv contains no products.');
        }

        return [$names, $errors];
    }

    /**
     * Keeps only the four nutrients of known products (about 31 000 values for
     * SR Legacy).
     *
     * @param  array<int|string, string>  $names
     * @param  array<int|string, string>  $errors
     * @return array{array<int|string, array<string, string|null>>, array<int|string, string>}
     */
    private function readNutrients(UsdaDataset $dataset, array $names, array $errors): array
    {
        $fields = [];

        foreach (NutrientField::cases() as $field) {
            $fields[$field->fdcId()] = $field;
        }

        $values = [];

        foreach ($dataset->rows('food_nutrient.csv') as $row) {
            $field = $fields[$row['nutrient_id']] ?? null;
            $fdcId = $row['fdc_id'];

            if ($field === null || ! isset($names[$fdcId])) {
                continue;
            }

            try {
                // An empty amount means "no data", which is not the same as zero.
                $value = $row['amount'] === '' ? null : $field->parse($row['amount']);
            } catch (InvalidDecimalValue $e) {
                $errors[$fdcId] = "{$field->value}: {$e->reason}";

                continue;
            }

            if (array_key_exists($field->value, $values[$fdcId] ?? []) && $values[$fdcId][$field->value] !== $value) {
                $errors[$fdcId] = "{$field->value}: conflicting duplicate values";
            }

            $values[$fdcId][$field->value] = $value;
        }

        return [$values, $errors];
    }
}

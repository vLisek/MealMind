<?php

namespace App\Services\Ingredients\Usda;

use App\Exceptions\Ingredients\UsdaDatasetError;
use Generator;

/**
 * Reads the CSV files of one SR Legacy release from a local directory. Rows are
 * streamed; no file is ever loaded into memory as a whole.
 */
final class UsdaDataset
{
    private const COLUMNS = [
        'food.csv' => ['fdc_id', 'data_type', 'description'],
        'food_nutrient.csv' => ['fdc_id', 'nutrient_id', 'amount'],
        'nutrient.csv' => ['id', 'unit_name'],
    ];

    private function __construct(
        private readonly string $directory,
    ) {}

    /**
     * Checks presence, checksums and headers of every file that will be read.
     *
     * @param  array<string, string>  $checksums  file name => SHA-256
     *
     * @throws UsdaDatasetError
     */
    public static function open(string $directory, array $checksums): self
    {
        $dataset = new self(rtrim($directory, '/\\'));

        foreach (self::COLUMNS as $file => $columns) {
            $path = $dataset->directory.'/'.$file;

            if (! is_file($path) || ! is_readable($path)) {
                throw new UsdaDatasetError("Missing or unreadable file: {$file}");
            }

            if (! hash_equals($checksums[$file] ?? '', (string) hash_file('sha256', $path))) {
                throw new UsdaDatasetError("Checksum of {$file} does not match the selected release.");
            }

            // Reading the header (and nothing else) validates the columns.
            $dataset->rows($file)->current();
        }

        return $dataset;
    }

    /**
     * @return Generator<int, array<string, string>> rows limited to the required columns
     *
     * @throws UsdaDatasetError
     */
    public function rows(string $file): Generator
    {
        $columns = self::COLUMNS[$file];
        $handle = fopen($this->directory.'/'.$file, 'rb');

        if ($handle === false) {
            throw new UsdaDatasetError("Cannot open file: {$file}");
        }

        try {
            $header = fgetcsv($handle, escape: '');

            if ($header === false) {
                throw new UsdaDatasetError("Empty file: {$file}");
            }

            $header[0] = preg_replace('/\A\x{FEFF}/u', '', (string) $header[0]);
            $positions = [];

            foreach ($columns as $column) {
                $position = array_search($column, $header, true);

                if ($position === false) {
                    throw new UsdaDatasetError("Missing column {$column} in {$file}");
                }

                $positions[$column] = $position;
            }

            $line = 1;

            while (($fields = fgetcsv($handle, escape: '')) !== false) {
                $line++;

                // A blank line is reported by fgetcsv as a single null field.
                if ($fields === [null]) {
                    continue;
                }

                if (count($fields) !== count($header)) {
                    throw new UsdaDatasetError("Wrong number of fields in {$file}, record {$line}");
                }

                yield $line => array_map(fn (int $position): string => (string) $fields[$position], $positions);
            }
        } finally {
            fclose($handle);
        }
    }
}

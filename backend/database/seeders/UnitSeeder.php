<?php

namespace Database\Seeders;

use App\Enums\UnitDimension;
use App\Models\Unit;
use App\Services\Units\UnitAliasNormalizer;
use App\Services\Units\UnitDictionary;
use Brick\Math\BigDecimal;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Reference data for every environment: php artisan db:seed --class=UnitSeeder
 *
 * Repeatable. Adds missing units and aliases and never rewrites existing rows;
 * a unit whose dimension, factor or base flag differs from the dictionary stops
 * the whole run, because stored quantities depend on them.
 */
class UnitSeeder extends Seeder
{
    public function run(): void
    {
        $normalizer = app(UnitAliasNormalizer::class);

        DB::transaction(function () use ($normalizer): void {
            foreach (UnitDictionary::definitions() as $code => $definition) {
                $unit = Unit::query()->where('code', $code)->first();

                if ($unit === null) {
                    $unit = Unit::query()->create([
                        'code' => $code,
                        'name' => $definition['name'],
                        'symbol' => $definition['symbol'],
                        'dimension' => $definition['dimension'],
                        'conversion_factor' => $definition['factor'],
                        'is_base' => $definition['is_base'],
                    ]);
                } else {
                    $this->assertMatches($unit, $definition);
                }

                $existing = $unit->aliases()->pluck('normalized_alias')->flip()->all();

                foreach ($definition['aliases'] as $locale => $aliases) {
                    foreach ($aliases as $alias) {
                        $normalized = $normalizer->normalize($alias);

                        if (isset($existing[$normalized])) {
                            continue;
                        }

                        $unit->aliases()->create([
                            'alias' => $alias,
                            'normalized_alias' => $normalized,
                            'locale' => $locale === '' ? null : $locale,
                        ]);
                        $existing[$normalized] = true;
                    }
                }
            }
        });
    }

    /**
     * @param  array{dimension: UnitDimension, factor: ?string, is_base: bool}  $definition
     */
    private function assertMatches(Unit $unit, array $definition): void
    {
        $sameFactor = $definition['factor'] === null || $unit->conversion_factor === null
            ? $definition['factor'] === $unit->conversion_factor
            : BigDecimal::of($definition['factor'])->isEqualTo($unit->conversion_factor);

        if ($unit->dimension !== $definition['dimension'] || $unit->is_base !== $definition['is_base'] || ! $sameFactor) {
            throw new RuntimeException(
                "Unit [{$unit->code}] exists with a different dimension, conversion factor or base flag than the dictionary."
            );
        }
    }
}

<?php

namespace App\Services\Units;

use App\Enums\MeasurementSystem;
use App\Enums\UnitDimension;

/**
 * The single definition of the units MealMind ships with (#46).
 *
 * `factor` is the number of base units (g, ml, piece) in one unit; `null` means
 * the unit has no universal size and needs product data. `system` is set only
 * where the same label means different sizes elsewhere. The dimension and factor
 * of a released code never change: a different size is a new code.
 *
 * Kitchen measures (tsp 5 ml, tbsp 15 ml, cup_metric 250 ml) are a MealMind
 * convention, not a worldwide equivalence.
 */
final class UnitDictionary
{
    /**
     * @return array<string, array{name: string, symbol: string, dimension: UnitDimension, factor: ?string, is_base: bool, system: ?MeasurementSystem, aliases: array<string, list<string>>}>
     */
    public static function definitions(): array
    {
        $mass = UnitDimension::Mass;
        $volume = UnitDimension::Volume;
        $count = UnitDimension::Count;
        $metric = MeasurementSystem::Metric;
        $us = MeasurementSystem::UsCustomary;
        $imperial = MeasurementSystem::Imperial;

        return [
            // Mass
            'g' => self::unit('Gram', 'g', $mass, '1', ['g'], ['gram', 'gramy', 'gramów'], ['gram', 'grams'], isBase: true),
            'mg' => self::unit('Miligram', 'mg', $mass, '0.001', ['mg'], ['miligram', 'miligramy', 'miligramów'], ['milligram', 'milligrams']),
            'dag' => self::unit('Dekagram', 'dag', $mass, '10', ['dag'], ['dkg', 'deko', 'dekagram', 'dekagramy', 'dekagramów'], ['decagram', 'decagrams']),
            'kg' => self::unit('Kilogram', 'kg', $mass, '1000', ['kg'], ['kilo', 'kilogram', 'kilogramy', 'kilogramów'], ['kilogram', 'kilograms']),
            'oz' => self::unit('Uncja', 'oz', $mass, '28.349523125', ['oz'], ['uncja', 'uncje', 'uncji'], ['ounce', 'ounces']),
            'lb' => self::unit('Funt', 'lb', $mass, '453.59237', ['lb'], ['funt', 'funty', 'funtów'], ['lbs', 'pound', 'pounds']),
            'pinch' => self::unit('Szczypta', 'szczypta', $mass, null, [], ['szczypta', 'szczypty', 'szczypt'], ['pinch', 'pinches']),

            // Volume
            'ml' => self::unit('Mililitr', 'ml', $volume, '1', ['ml'], ['mililitr', 'mililitry', 'mililitrów'], ['milliliter', 'milliliters', 'millilitre', 'millilitres'], isBase: true),
            'cl' => self::unit('Centylitr', 'cl', $volume, '10', ['cl'], ['centylitr', 'centylitry', 'centylitrów'], ['centiliter', 'centiliters', 'centilitre', 'centilitres']),
            'dl' => self::unit('Decylitr', 'dl', $volume, '100', ['dl'], ['decylitr', 'decylitry', 'decylitrów'], ['deciliter', 'deciliters', 'decilitre', 'decilitres']),
            'l' => self::unit('Litr', 'l', $volume, '1000', ['l'], ['litr', 'litry', 'litrów'], ['liter', 'liters', 'litre', 'litres']),
            'tsp' => self::unit('Łyżeczka', 'łyżeczka', $volume, '5', [], ['łyżeczka', 'łyżeczki', 'łyżeczek'], ['tsp', 'teaspoon', 'teaspoons'], system: $metric),
            'tbsp' => self::unit('Łyżka stołowa', 'łyżka', $volume, '15', [], ['łyżka', 'łyżki', 'łyżek', 'łyżka stołowa'], ['tbsp', 'tbs', 'tbls', 'tblsp', 'tablespoon', 'tablespoons'], system: $metric),
            'cup_metric' => self::unit('Szklanka', 'szkl.', $volume, '250', [], ['szkl', 'szklanka', 'szklanki', 'szklanek'], ['cup', 'cups', 'metric cup'], system: $metric),
            'tsp_us' => self::unit('Łyżeczka (US)', 'tsp (US)', $volume, '4.928921594', [], [], ['tsp', 'teaspoon', 'teaspoons', 'us tsp', 'us teaspoon'], system: $us),
            'tbsp_us' => self::unit('Łyżka (US)', 'tbsp (US)', $volume, '14.786764781', [], [], ['tbsp', 'tbs', 'tbls', 'tblsp', 'tablespoon', 'tablespoons', 'us tbsp', 'us tablespoon'], system: $us),
            'cup_us' => self::unit('Szklanka (US)', 'cup (US)', $volume, '236.5882365', [], [], ['cup', 'cups', 'us cup'], system: $us),
            'fl_oz_us' => self::unit('Uncja płynu (US)', 'fl oz (US)', $volume, '29.573529563', [], [], ['fl oz', 'fluid ounce', 'fluid ounces', 'us fl oz'], system: $us),
            'fl_oz_imp' => self::unit('Uncja płynu (imperialna)', 'fl oz (imp.)', $volume, '28.4130625', [], [], ['fl oz', 'fluid ounce', 'fluid ounces', 'imperial fl oz'], system: $imperial),
            'teacup' => self::unit('Filiżanka', 'filiż.', $volume, null, [], ['filiż', 'filiżanka', 'filiżanki', 'filiżanek'], ['teacup', 'teacups']),

            // Count
            'piece' => self::unit('Sztuka', 'szt.', $count, '1', [], ['szt', 'sztuka', 'sztuki', 'sztuk'], ['pc', 'pcs', 'piece', 'pieces'], isBase: true),
            'dozen' => self::unit('Tuzin', 'tuzin', $count, '12', [], ['tuzin', 'tuziny', 'tuzinów'], ['dozen', 'dozens']),
            'clove' => self::unit('Ząbek', 'ząbek', $count, null, [], ['ząbek', 'ząbki', 'ząbków'], ['clove', 'cloves']),
            'slice' => self::unit('Plasterek', 'plaster', $count, null, [], ['plaster', 'plasterek', 'plasterki', 'plasterków', 'plastry', 'plastrów'], ['slice', 'slices']),
            'package' => self::unit('Opakowanie', 'op.', $count, null, [], ['op', 'opak', 'opakowanie', 'opakowania', 'opakowań'], ['package', 'packages', 'pack', 'packs']),
            'can' => self::unit('Puszka', 'puszka', $count, null, [], ['puszka', 'puszki', 'puszek'], ['can', 'cans', 'tin', 'tins']),
            'bunch' => self::unit('Pęczek', 'pęczek', $count, null, [], ['pęczek', 'pęczki', 'pęczków'], ['bunch', 'bunches']),
            'handful' => self::unit('Garść', 'garść', $count, null, [], ['garść', 'garście', 'garści'], ['handful', 'handfuls']),
        ];
    }

    /**
     * @param  list<string>  $symbols  labels without a language
     * @param  list<string>  $polish
     * @param  list<string>  $english
     * @return array{name: string, symbol: string, dimension: UnitDimension, factor: ?string, is_base: bool, system: ?MeasurementSystem, aliases: array<string, list<string>>}
     */
    private static function unit(
        string $name,
        string $symbol,
        UnitDimension $dimension,
        ?string $factor,
        array $symbols,
        array $polish,
        array $english,
        bool $isBase = false,
        ?MeasurementSystem $system = null,
    ): array {
        return [
            'name' => $name,
            'symbol' => $symbol,
            'dimension' => $dimension,
            'factor' => $factor,
            'is_base' => $isBase,
            'system' => $system,
            'aliases' => ['' => $symbols, 'pl' => $polish, 'en' => $english],
        ];
    }
}

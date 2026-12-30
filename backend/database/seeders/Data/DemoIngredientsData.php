<?php

namespace Database\Seeders\Data;

/**
 * Curated product definitions used by `DemoRecipeSeeder` (#51).
 *
 * - USDA products carry authentic `fdc_id`, `source_name`, and per-100 g
 *   nutrition values extracted from USDA FoodData Central SR Legacy
 *   (`sr_legacy_2018-04`, CC0 1.0). Products are matched exclusively by
 *   `(source = 'usda_fdc', external_id = fdc_id)` so they stay 100% compatible
 *   with `php artisan ingredients:import-usda` in either execution order.
 * - Densities (`density_g_per_ml`) and unit conversions (`grams_per_unit`)
 *   derive from USDA SR Legacy `food_portion.csv`.
 * - Dietary properties are documented independently of USDA with explicit
 *   review provenance (`review:mealmind-demo-v1`), following #49 rules.
 * - Two manual demo products (`homemade_veg_broth`, `homemade_herb_blend`)
 *   provide realistic incomplete-data cases for #48 (`partial`, `unavailable`)
 *   and #49 (`unknown`).
 */
final class DemoIngredientsData
{
    public const USDA_SOURCE_VERSION = 'sr_legacy_2018-04';

    public const CONVERSION_SOURCE = 'usda_sr_legacy_2018-04_food_portion';

    public const DIETARY_REVIEW_SOURCE = 'review:mealmind-demo-v1';

    /**
     * Common dietary baseline for unprocessed single-ingredient plant foods.
     *
     * @return array<string, string>
     */
    private static function plainPlantDietary(array $overrides = []): array
    {
        return array_merge([
            'diet:vegan' => 'present',
            'allergen:gluten' => 'absent',
            'allergen:milk' => 'absent',
            'allergen:eggs' => 'absent',
            'allergen:peanuts' => 'absent',
            'allergen:tree_nuts' => 'absent',
            'allergen:soy' => 'absent',
            'allergen:fish' => 'absent',
            'allergen:sesame' => 'absent',
            'allergen:celery' => 'absent',
            'intolerance:lactose' => 'absent',
            'intolerance:gluten' => 'absent',
            'restriction:pork' => 'absent',
            'restriction:beef' => 'absent',
        ], $overrides);
    }

    /**
     * Common dietary baseline for vegetarian dairy / egg / honey products.
     *
     * @return array<string, string>
     */
    private static function vegetarianDietary(array $overrides = []): array
    {
        return array_merge([
            'diet:vegan' => 'absent',
            'diet:vegetarian' => 'present',
            'allergen:gluten' => 'absent',
            'allergen:milk' => 'absent',
            'allergen:eggs' => 'absent',
            'allergen:peanuts' => 'absent',
            'allergen:tree_nuts' => 'absent',
            'allergen:soy' => 'absent',
            'allergen:fish' => 'absent',
            'allergen:sesame' => 'absent',
            'allergen:celery' => 'absent',
            'intolerance:lactose' => 'absent',
            'intolerance:gluten' => 'absent',
            'restriction:pork' => 'absent',
            'restriction:beef' => 'absent',
        ], $overrides);
    }

    /**
     * Common dietary baseline for fish products.
     *
     * @return array<string, string>
     */
    private static function fishDietary(): array
    {
        return [
            'diet:vegan' => 'absent',
            'diet:vegetarian' => 'absent',
            'diet:pescatarian' => 'present',
            'allergen:gluten' => 'absent',
            'allergen:milk' => 'absent',
            'allergen:eggs' => 'absent',
            'allergen:peanuts' => 'absent',
            'allergen:tree_nuts' => 'absent',
            'allergen:soy' => 'absent',
            'allergen:fish' => 'present',
            'allergen:sesame' => 'absent',
            'allergen:celery' => 'absent',
            'intolerance:lactose' => 'absent',
            'intolerance:gluten' => 'absent',
            'restriction:pork' => 'absent',
            'restriction:beef' => 'absent',
        ];
    }

    /**
     * Common dietary baseline for meat products.
     *
     * @return array<string, string>
     */
    private static function meatDietary(array $overrides = []): array
    {
        return array_merge([
            'diet:pescatarian' => 'absent',
            'allergen:gluten' => 'absent',
            'allergen:milk' => 'absent',
            'allergen:eggs' => 'absent',
            'allergen:peanuts' => 'absent',
            'allergen:tree_nuts' => 'absent',
            'allergen:soy' => 'absent',
            'allergen:fish' => 'absent',
            'allergen:sesame' => 'absent',
            'allergen:celery' => 'absent',
            'intolerance:lactose' => 'absent',
            'intolerance:gluten' => 'absent',
            'restriction:pork' => 'absent',
            'restriction:beef' => 'absent',
        ], $overrides);
    }

    /**
     * @return array<string, array{
     *     name: string,
     *     description: string,
     *     usda_fdc_id: ?string,
     *     usda_source_name: ?string,
     *     aliases: list<array{name: string, locale: ?string}>,
     *     density_g_per_ml: ?string,
     *     nutrition: ?array{
     *         energy_kcal: ?string,
     *         protein_g: ?string,
     *         carbohydrates_g: ?string,
     *         fat_g: ?string
     *     },
     *     conversions: array<string, string>,
     *     dietary: array<string, string>,
     *     dietary_notes?: array<string, string>
     * }>
     */
    public static function definitions(): array
    {
        return [
            'oats' => [
                'name' => 'Płatki owsiane',
                'description' => 'Płatki owsiane suche (USDA SR Legacy).',
                'usda_fdc_id' => '173904',
                'usda_source_name' => 'Cereals, oats, regular and quick, not fortified, dry',
                'aliases' => [
                    ['name' => 'Płatki owsiane górskie', 'locale' => 'pl'],
                    ['name' => 'Rolled oats', 'locale' => 'en'],
                ],
                'density_g_per_ml' => '0.342367',
                'nutrition' => [
                    'energy_kcal' => '379.0000',
                    'protein_g' => '13.1500',
                    'carbohydrates_g' => '67.7000',
                    'fat_g' => '6.5200',
                ],
                'conversions' => [],
                'dietary' => self::plainPlantDietary([
                    'allergen:gluten' => 'may_contain',
                    'intolerance:gluten' => 'may_contain',
                ]),
                'dietary_notes' => [
                    'allergen:gluten' => 'Owies niecertyfikowany może zawierać śladowe ilości glutenu z linii produkcyjnych.',
                    'intolerance:gluten' => 'Owies niecertyfikowany może zawierać śladowe ilości glutenu.',
                ],
            ],
            'banana' => [
                'name' => 'Banan',
                'description' => 'Świeży banan bez skórki (USDA SR Legacy).',
                'usda_fdc_id' => '173944',
                'usda_source_name' => 'Bananas, raw',
                'aliases' => [
                    ['name' => 'Banany świeże', 'locale' => 'pl'],
                    ['name' => 'Banana raw', 'locale' => 'en'],
                ],
                'density_g_per_ml' => null,
                'nutrition' => [
                    'energy_kcal' => '89.0000',
                    'protein_g' => '1.0900',
                    'carbohydrates_g' => '22.8400',
                    'fat_g' => '0.3300',
                ],
                'conversions' => [
                    'piece' => '101.000000',
                ],
                'dietary' => self::plainPlantDietary(),
            ],
            'walnuts' => [
                'name' => 'Orzechy włoskie',
                'description' => 'Łuskane orzechy włoskie (USDA SR Legacy).',
                'usda_fdc_id' => '170187',
                'usda_source_name' => 'Nuts, walnuts, english',
                'aliases' => [
                    ['name' => 'Orzechy włoskie łuskane', 'locale' => 'pl'],
                    ['name' => 'Walnuts', 'locale' => 'en'],
                ],
                'density_g_per_ml' => null,
                'nutrition' => [
                    'energy_kcal' => '654.0000',
                    'protein_g' => '15.2300',
                    'carbohydrates_g' => '13.7100',
                    'fat_g' => '65.2100',
                ],
                'conversions' => [],
                'dietary' => self::plainPlantDietary([
                    'allergen:tree_nuts' => 'present',
                ]),
            ],
            'soy_milk' => [
                'name' => 'Napój sojowy',
                'description' => 'Napój sojowy niesłodzony / oryginalny (USDA SR Legacy).',
                'usda_fdc_id' => '172446',
                'usda_source_name' => 'Soymilk, original and vanilla, unfortified',
                'aliases' => [
                    ['name' => 'Mleko sojowe', 'locale' => 'pl'],
                    ['name' => 'Soymilk', 'locale' => 'en'],
                ],
                'density_g_per_ml' => '1.027102',
                'nutrition' => [
                    'energy_kcal' => '54.0000',
                    'protein_g' => '3.2700',
                    'carbohydrates_g' => '6.2800',
                    'fat_g' => '1.7500',
                ],
                'conversions' => [],
                'dietary' => self::plainPlantDietary([
                    'allergen:soy' => 'present',
                ]),
            ],
            'cinnamon' => [
                'name' => 'Cynamon mielony',
                'description' => 'Przyprawa cynamon mielony (USDA SR Legacy).',
                'usda_fdc_id' => '171320',
                'usda_source_name' => 'Spices, cinnamon, ground',
                'aliases' => [
                    ['name' => 'Cynamon', 'locale' => 'pl'],
                    ['name' => 'Ground cinnamon', 'locale' => 'en'],
                ],
                'density_g_per_ml' => '0.527499',
                'nutrition' => [
                    'energy_kcal' => '247.0000',
                    'protein_g' => '3.9900',
                    'carbohydrates_g' => '80.5900',
                    'fat_g' => '1.2400',
                ],
                'conversions' => [],
                'dietary' => self::plainPlantDietary(),
            ],
            'egg' => [
                'name' => 'Jajko kurze',
                'description' => 'Świeże jajko kurze całe (USDA SR Legacy).',
                'usda_fdc_id' => '171287',
                'usda_source_name' => 'Egg, whole, raw, fresh',
                'aliases' => [
                    ['name' => 'Jajka kurze', 'locale' => 'pl'],
                    ['name' => 'Egg whole raw', 'locale' => 'en'],
                ],
                'density_g_per_ml' => null,
                'nutrition' => [
                    'energy_kcal' => '143.0000',
                    'protein_g' => '12.5600',
                    'carbohydrates_g' => '0.7200',
                    'fat_g' => '9.5100',
                ],
                'conversions' => [
                    'piece' => '50.000000',
                ],
                'dietary' => self::vegetarianDietary([
                    'allergen:eggs' => 'present',
                ]),
            ],
            'tomato_canned' => [
                'name' => 'Pomidory krojone z puszki',
                'description' => 'Pomidory konserwowe w soku pomidorowym (USDA SR Legacy).',
                'usda_fdc_id' => '170051',
                'usda_source_name' => 'Tomatoes, red, ripe, canned, packed in tomato juice',
                'aliases' => [
                    ['name' => 'Pomidory w puszce', 'locale' => 'pl'],
                    ['name' => 'Canned tomatoes', 'locale' => 'en'],
                ],
                'density_g_per_ml' => '1.014421',
                'nutrition' => [
                    'energy_kcal' => '16.0000',
                    'protein_g' => '0.7900',
                    'carbohydrates_g' => '3.4700',
                    'fat_g' => '0.2500',
                ],
                'conversions' => [],
                'dietary' => self::plainPlantDietary(),
            ],
            'tomato_raw' => [
                'name' => 'Pomidor świeży',
                'description' => 'Świeży dojrzały pomidor (USDA SR Legacy).',
                'usda_fdc_id' => '170457',
                'usda_source_name' => 'Tomatoes, red, ripe, raw, year round average',
                'aliases' => [
                    ['name' => 'Pomidory świeże', 'locale' => 'pl'],
                    ['name' => 'Fresh tomato', 'locale' => 'en'],
                ],
                'density_g_per_ml' => null,
                'nutrition' => [
                    'energy_kcal' => '18.0000',
                    'protein_g' => '0.8800',
                    'carbohydrates_g' => '3.8900',
                    'fat_g' => '0.2000',
                ],
                'conversions' => [],
                'dietary' => self::plainPlantDietary(),
            ],
            'onion' => [
                'name' => 'Cebula żółta',
                'description' => 'Świeża cebula surowa (USDA SR Legacy).',
                'usda_fdc_id' => '170000',
                'usda_source_name' => 'Onions, raw',
                'aliases' => [
                    ['name' => 'Cebula', 'locale' => 'pl'],
                    ['name' => 'Onion raw', 'locale' => 'en'],
                ],
                'density_g_per_ml' => null,
                'nutrition' => [
                    'energy_kcal' => '40.0000',
                    'protein_g' => '1.1000',
                    'carbohydrates_g' => '9.3400',
                    'fat_g' => '0.1000',
                ],
                'conversions' => [
                    'piece' => '150.000000',
                ],
                'dietary' => self::plainPlantDietary(),
            ],
            'garlic' => [
                'name' => 'Czosnek świeży',
                'description' => 'Świeży czosnek surowy (USDA SR Legacy).',
                'usda_fdc_id' => '169230',
                'usda_source_name' => 'Garlic, raw',
                'aliases' => [
                    ['name' => 'Czosnek', 'locale' => 'pl'],
                    ['name' => 'Garlic raw', 'locale' => 'en'],
                ],
                'density_g_per_ml' => null,
                'nutrition' => [
                    'energy_kcal' => '149.0000',
                    'protein_g' => '6.3600',
                    'carbohydrates_g' => '33.0600',
                    'fat_g' => '0.5000',
                ],
                'conversions' => [
                    'clove' => '3.000000',
                ],
                'dietary' => self::plainPlantDietary(),
            ],
            'olive_oil' => [
                'name' => 'Oliwa z oliwek',
                'description' => 'Oliwa z oliwek do sałatek i gotowania (USDA SR Legacy).',
                'usda_fdc_id' => '171413',
                'usda_source_name' => 'Oil, olive, salad or cooking',
                'aliases' => [
                    ['name' => 'Oliwa extra virgin', 'locale' => 'pl'],
                    ['name' => 'Olive oil', 'locale' => 'en'],
                ],
                'density_g_per_ml' => '0.912979',
                'nutrition' => [
                    'energy_kcal' => '884.0000',
                    'protein_g' => '0.0000',
                    'carbohydrates_g' => '0.0000',
                    'fat_g' => '100.0000',
                ],
                'conversions' => [],
                'dietary' => self::plainPlantDietary(),
            ],
            'butter' => [
                'name' => 'Masło niesolone',
                'description' => 'Masło śmietankowe niesolone (USDA SR Legacy).',
                'usda_fdc_id' => '173430',
                'usda_source_name' => 'Butter, without salt',
                'aliases' => [
                    ['name' => 'Masło', 'locale' => 'pl'],
                    ['name' => 'Unsalted butter', 'locale' => 'en'],
                ],
                'density_g_per_ml' => '0.959473',
                'nutrition' => [
                    'energy_kcal' => '717.0000',
                    'protein_g' => '0.8500',
                    'carbohydrates_g' => '0.0600',
                    'fat_g' => '81.1100',
                ],
                'conversions' => [],
                'dietary' => self::vegetarianDietary([
                    'allergen:milk' => 'present',
                    'intolerance:lactose' => 'present',
                ]),
            ],
            'chives' => [
                'name' => 'Szczypiorek świeży',
                'description' => 'Świeży szczypiorek surowy (USDA SR Legacy).',
                'usda_fdc_id' => '169994',
                'usda_source_name' => 'Chives, raw',
                'aliases' => [
                    ['name' => 'Szczypiorek', 'locale' => 'pl'],
                    ['name' => 'Chives', 'locale' => 'en'],
                ],
                'density_g_per_ml' => '0.202884',
                'nutrition' => [
                    'energy_kcal' => '30.0000',
                    'protein_g' => '3.2700',
                    'carbohydrates_g' => '4.3500',
                    'fat_g' => '0.7300',
                ],
                'conversions' => [],
                'dietary' => self::plainPlantDietary(),
            ],
            'bread_whole' => [
                'name' => 'Chleb pełnoziarnisty pszenny',
                'description' => 'Pieczywo pełnoziarniste pszenne (USDA SR Legacy).',
                'usda_fdc_id' => '172688',
                'usda_source_name' => 'Bread, whole-wheat, commercially prepared',
                'aliases' => [
                    ['name' => 'Chleb pełnoziarnisty', 'locale' => 'pl'],
                    ['name' => 'Whole wheat bread', 'locale' => 'en'],
                ],
                'density_g_per_ml' => null,
                'nutrition' => [
                    'energy_kcal' => '252.0000',
                    'protein_g' => '12.4500',
                    'carbohydrates_g' => '42.7100',
                    'fat_g' => '3.5000',
                ],
                'conversions' => [
                    'slice' => '32.000000',
                ],
                'dietary' => self::plainPlantDietary([
                    'allergen:gluten' => 'present',
                    'intolerance:gluten' => 'present',
                ]),
            ],
            'avocado' => [
                'name' => 'Awokado',
                'description' => 'Świeże dojrzałe awokado (USDA SR Legacy).',
                'usda_fdc_id' => '171705',
                'usda_source_name' => 'Avocados, raw, all commercial varieties',
                'aliases' => [
                    ['name' => 'Awokado świeże', 'locale' => 'pl'],
                    ['name' => 'Avocado', 'locale' => 'en'],
                ],
                'density_g_per_ml' => null,
                'nutrition' => [
                    'energy_kcal' => '160.0000',
                    'protein_g' => '2.0000',
                    'carbohydrates_g' => '8.5300',
                    'fat_g' => '14.6600',
                ],
                'conversions' => [
                    'piece' => '201.000000',
                ],
                'dietary' => self::plainPlantDietary(),
            ],
            'salmon_smoked' => [
                'name' => 'Łosoś wędzony',
                'description' => 'Łosoś wędzony bez ości (USDA SR Legacy).',
                'usda_fdc_id' => '173687',
                'usda_source_name' => 'Fish, salmon, chinook, smoked',
                'aliases' => [
                    ['name' => 'Łosoś wędzony na zimno', 'locale' => 'pl'],
                    ['name' => 'Smoked salmon', 'locale' => 'en'],
                ],
                'density_g_per_ml' => null,
                'nutrition' => [
                    'energy_kcal' => '117.0000',
                    'protein_g' => '18.2800',
                    'carbohydrates_g' => '0.0000',
                    'fat_g' => '4.3200',
                ],
                'conversions' => [],
                'dietary' => self::fishDietary(),
            ],
            'salmon_raw' => [
                'name' => 'Łosoś atlantycki surowy',
                'description' => 'Świeży filet z łososia atlantyckiego (USDA SR Legacy).',
                'usda_fdc_id' => '175167',
                'usda_source_name' => 'Fish, salmon, Atlantic, farmed, raw',
                'aliases' => [
                    ['name' => 'Łosoś świeży', 'locale' => 'pl'],
                    ['name' => 'Atlantic salmon raw', 'locale' => 'en'],
                ],
                'density_g_per_ml' => null,
                'nutrition' => [
                    'energy_kcal' => '208.0000',
                    'protein_g' => '20.4200',
                    'carbohydrates_g' => '0.0000',
                    'fat_g' => '13.4200',
                ],
                'conversions' => [],
                'dietary' => self::fishDietary(),
            ],
            'chickpeas' => [
                'name' => 'Ciecierzyca konserwowa odsączona',
                'description' => 'Ciecierzyca z puszki bez zalewy (USDA SR Legacy).',
                'usda_fdc_id' => '173800',
                'usda_source_name' => 'Chickpeas (garbanzo beans, bengal gram), mature seeds, canned, drained solids',
                'aliases' => [
                    ['name' => 'Ciecierzyca z puszki', 'locale' => 'pl'],
                    ['name' => 'Canned chickpeas', 'locale' => 'en'],
                ],
                'density_g_per_ml' => null,
                'nutrition' => [
                    'energy_kcal' => '139.0000',
                    'protein_g' => '7.0500',
                    'carbohydrates_g' => '22.5300',
                    'fat_g' => '2.7700',
                ],
                'conversions' => [
                    'can' => '253.000000',
                ],
                'dietary' => self::plainPlantDietary(),
            ],
            'spinach' => [
                'name' => 'Szpinak świeży',
                'description' => 'Świeże liście szpinaku (USDA SR Legacy).',
                'usda_fdc_id' => '168462',
                'usda_source_name' => 'Spinach, raw',
                'aliases' => [
                    ['name' => 'Szpinak baby', 'locale' => 'pl'],
                    ['name' => 'Raw spinach', 'locale' => 'en'],
                ],
                'density_g_per_ml' => null,
                'nutrition' => [
                    'energy_kcal' => '23.0000',
                    'protein_g' => '2.8600',
                    'carbohydrates_g' => '3.6300',
                    'fat_g' => '0.3900',
                ],
                'conversions' => [],
                'dietary' => self::plainPlantDietary(),
            ],
            'coconut_milk' => [
                'name' => 'Mleczko kokosowe z puszki',
                'description' => 'Mleczko kokosowe konserwowe (USDA SR Legacy).',
                'usda_fdc_id' => '170173',
                'usda_source_name' => 'Nuts, coconut milk, canned (liquid expressed from grated meat and water)',
                'aliases' => [
                    ['name' => 'Mleko kokosowe', 'locale' => 'pl'],
                    ['name' => 'Coconut milk canned', 'locale' => 'en'],
                ],
                'density_g_per_ml' => '0.955246',
                'nutrition' => [
                    'energy_kcal' => '197.0000',
                    'protein_g' => '2.0200',
                    'carbohydrates_g' => '2.8100',
                    'fat_g' => '21.3300',
                ],
                'conversions' => [],
                'dietary' => self::plainPlantDietary(),
            ],
            'rice_white' => [
                'name' => 'Ryż biały długoziarnisty',
                'description' => 'Ryż biały długoziarnisty surowy (USDA SR Legacy).',
                'usda_fdc_id' => '169756',
                'usda_source_name' => 'Rice, white, long-grain, regular, raw, unenriched',
                'aliases' => [
                    ['name' => 'Ryż biały', 'locale' => 'pl'],
                    ['name' => 'White rice raw', 'locale' => 'en'],
                ],
                'density_g_per_ml' => '0.781949',
                'nutrition' => [
                    'energy_kcal' => '365.0000',
                    'protein_g' => '7.1300',
                    'carbohydrates_g' => '79.9500',
                    'fat_g' => '0.6600',
                ],
                'conversions' => [],
                'dietary' => self::plainPlantDietary(),
            ],
            'broccoli' => [
                'name' => 'Brokuł świeży',
                'description' => 'Świeże różyczki brokułu (USDA SR Legacy).',
                'usda_fdc_id' => '170379',
                'usda_source_name' => 'Broccoli, raw',
                'aliases' => [
                    ['name' => 'Brokuły', 'locale' => 'pl'],
                    ['name' => 'Broccoli raw', 'locale' => 'en'],
                ],
                'density_g_per_ml' => null,
                'nutrition' => [
                    'energy_kcal' => '34.0000',
                    'protein_g' => '2.8200',
                    'carbohydrates_g' => '6.6400',
                    'fat_g' => '0.3700',
                ],
                'conversions' => [],
                'dietary' => self::plainPlantDietary(),
            ],
            'chicken_breast' => [
                'name' => 'Pierś z kurczaka bez skóry',
                'description' => 'Surowy filet z piersi kurczaka bez kości i skóry (USDA SR Legacy).',
                'usda_fdc_id' => '171077',
                'usda_source_name' => 'Chicken, broiler or fryers, breast, skinless, boneless, meat only, raw',
                'aliases' => [
                    ['name' => 'Filet z kurczaka', 'locale' => 'pl'],
                    ['name' => 'Chicken breast raw', 'locale' => 'en'],
                ],
                'density_g_per_ml' => null,
                'nutrition' => [
                    'energy_kcal' => '120.0000',
                    'protein_g' => '22.5000',
                    'carbohydrates_g' => '0.0000',
                    'fat_g' => '2.6200',
                ],
                'conversions' => [],
                'dietary' => self::meatDietary(),
            ],
            'pasta' => [
                'name' => 'Makaron pszenny suchy',
                'description' => 'Makaron pszenny suchy przed ugotowaniem (USDA SR Legacy).',
                'usda_fdc_id' => '168927',
                'usda_source_name' => 'Pasta, dry, unenriched',
                'aliases' => [
                    ['name' => 'Makaron penne', 'locale' => 'pl'],
                    ['name' => 'Dry pasta', 'locale' => 'en'],
                ],
                'density_g_per_ml' => null,
                'nutrition' => [
                    'energy_kcal' => '371.0000',
                    'protein_g' => '13.0400',
                    'carbohydrates_g' => '74.6700',
                    'fat_g' => '1.5100',
                ],
                'conversions' => [],
                'dietary' => self::plainPlantDietary([
                    'allergen:gluten' => 'present',
                    'intolerance:gluten' => 'present',
                ]),
            ],
            'sun_dried_tomatoes' => [
                'name' => 'Pomidory suszone',
                'description' => 'Suszone pomidory bez oleju (USDA SR Legacy).',
                'usda_fdc_id' => '168567',
                'usda_source_name' => 'Tomatoes, sun-dried',
                'aliases' => [
                    ['name' => 'Suszone pomidory', 'locale' => 'pl'],
                    ['name' => 'Sun-dried tomatoes', 'locale' => 'en'],
                ],
                'density_g_per_ml' => null,
                'nutrition' => [
                    'energy_kcal' => '258.0000',
                    'protein_g' => '14.1100',
                    'carbohydrates_g' => '55.7600',
                    'fat_g' => '2.9700',
                ],
                'conversions' => [],
                'dietary' => self::plainPlantDietary(),
            ],
            'cream' => [
                'name' => 'Śmietanka 30%',
                'description' => 'Śmietanka płynna do gotowania i ubijania (USDA SR Legacy).',
                'usda_fdc_id' => '170859',
                'usda_source_name' => 'Cream, fluid, heavy whipping',
                'aliases' => [
                    ['name' => 'Śmietanka słodka', 'locale' => 'pl'],
                    ['name' => 'Heavy cream', 'locale' => 'en'],
                ],
                'density_g_per_ml' => '1.005967',
                'nutrition' => [
                    'energy_kcal' => '340.0000',
                    'protein_g' => '2.8400',
                    'carbohydrates_g' => '2.8400',
                    'fat_g' => '36.0800',
                ],
                'conversions' => [],
                'dietary' => self::vegetarianDietary([
                    'allergen:milk' => 'present',
                    'intolerance:lactose' => 'present',
                ]),
            ],
            'parmesan' => [
                'name' => 'Parmezan tarty',
                'description' => 'Tarty ser twardy typu parmezan (USDA SR Legacy).',
                'usda_fdc_id' => '171247',
                'usda_source_name' => 'Cheese, parmesan, grated',
                'aliases' => [
                    ['name' => 'Ser parmezan', 'locale' => 'pl'],
                    ['name' => 'Grated parmesan', 'locale' => 'en'],
                ],
                'density_g_per_ml' => null,
                'nutrition' => [
                    'energy_kcal' => '420.0000',
                    'protein_g' => '28.4200',
                    'carbohydrates_g' => '13.9100',
                    'fat_g' => '27.8400',
                ],
                'conversions' => [],
                'dietary' => self::vegetarianDietary([
                    'allergen:milk' => 'present',
                    'intolerance:lactose' => 'absent',
                ]),
            ],
            'beef' => [
                'name' => 'Wołowina łopatka chuda',
                'description' => 'Chuda surowa wołowina do duszenia (USDA SR Legacy).',
                'usda_fdc_id' => '168653',
                'usda_source_name' => 'Beef, chuck, under blade center steak, boneless, Denver Cut, separable lean only, trimmed to 0" fat, select, raw',
                'aliases' => [
                    ['name' => 'Wołowina gulaszowa', 'locale' => 'pl'],
                    ['name' => 'Beef chuck raw', 'locale' => 'en'],
                ],
                'density_g_per_ml' => null,
                'nutrition' => [
                    'energy_kcal' => '157.0000',
                    'protein_g' => '19.7100',
                    'carbohydrates_g' => '0.2100',
                    'fat_g' => '8.5400',
                ],
                'conversions' => [],
                'dietary' => self::meatDietary([
                    'restriction:beef' => 'present',
                ]),
            ],
            'carrot' => [
                'name' => 'Marchew',
                'description' => 'Świeża marchew surowa (USDA SR Legacy).',
                'usda_fdc_id' => '170393',
                'usda_source_name' => 'Carrots, raw',
                'aliases' => [
                    ['name' => 'Marchewka', 'locale' => 'pl'],
                    ['name' => 'Carrot raw', 'locale' => 'en'],
                ],
                'density_g_per_ml' => null,
                'nutrition' => [
                    'energy_kcal' => '41.0000',
                    'protein_g' => '0.9300',
                    'carbohydrates_g' => '9.5800',
                    'fat_g' => '0.2400',
                ],
                'conversions' => [
                    'piece' => '72.000000',
                ],
                'dietary' => self::plainPlantDietary(),
            ],
            'potato' => [
                'name' => 'Ziemniaki',
                'description' => 'Surowe ziemniaki (USDA SR Legacy).',
                'usda_fdc_id' => '170026',
                'usda_source_name' => 'Potatoes, flesh and skin, raw',
                'aliases' => [
                    ['name' => 'Ziemniak', 'locale' => 'pl'],
                    ['name' => 'Potatoes raw', 'locale' => 'en'],
                ],
                'density_g_per_ml' => null,
                'nutrition' => [
                    'energy_kcal' => '77.0000',
                    'protein_g' => '2.0500',
                    'carbohydrates_g' => '17.4900',
                    'fat_g' => '0.0900',
                ],
                'conversions' => [
                    'piece' => '213.000000',
                ],
                'dietary' => self::plainPlantDietary(),
            ],
            'pork_loin' => [
                'name' => 'Schab wieprzowy surowy',
                'description' => 'Chudy surowy schab wieprzowy bez kości (USDA SR Legacy).',
                'usda_fdc_id' => '168230',
                'usda_source_name' => 'Pork, fresh, loin, whole, separable lean only, raw',
                'aliases' => [
                    ['name' => 'Schab wieprzowy', 'locale' => 'pl'],
                    ['name' => 'Pork loin raw', 'locale' => 'en'],
                ],
                'density_g_per_ml' => null,
                'nutrition' => [
                    'energy_kcal' => '143.0000',
                    'protein_g' => '21.4300',
                    'carbohydrates_g' => '0.0000',
                    'fat_g' => '5.6600',
                ],
                'conversions' => [],
                'dietary' => self::meatDietary([
                    'restriction:pork' => 'present',
                ]),
            ],
            'apple' => [
                'name' => 'Jabłko',
                'description' => 'Świeże jabłko ze skórką (USDA SR Legacy).',
                'usda_fdc_id' => '171688',
                'usda_source_name' => "Apples, raw, with skin (Includes foods for USDA's Food Distribution Program)",
                'aliases' => [
                    ['name' => 'Jabłka świeże', 'locale' => 'pl'],
                    ['name' => 'Apple raw', 'locale' => 'en'],
                ],
                'density_g_per_ml' => null,
                'nutrition' => [
                    'energy_kcal' => '52.0000',
                    'protein_g' => '0.2600',
                    'carbohydrates_g' => '13.8100',
                    'fat_g' => '0.1700',
                ],
                'conversions' => [
                    'piece' => '182.000000',
                ],
                'dietary' => self::plainPlantDietary(),
            ],
            'tofu' => [
                'name' => 'Tofu naturalne twarde',
                'description' => 'Tofu naturalne twarde (USDA SR Legacy).',
                'usda_fdc_id' => '172448',
                'usda_source_name' => 'Tofu, firm, prepared with calcium sulfate and magnesium chloride (nigari)',
                'aliases' => [
                    ['name' => 'Tofu naturalne', 'locale' => 'pl'],
                    ['name' => 'Firm tofu', 'locale' => 'en'],
                ],
                'density_g_per_ml' => null,
                'nutrition' => [
                    'energy_kcal' => '78.0000',
                    'protein_g' => '9.0400',
                    'carbohydrates_g' => '2.8500',
                    'fat_g' => '4.1700',
                ],
                'conversions' => [],
                'dietary' => self::plainPlantDietary([
                    'allergen:soy' => 'present',
                ]),
            ],
            'soy_sauce' => [
                'name' => 'Sos sojowy klasyczny (shoyu)',
                'description' => 'Tradycyjny sos sojowy z soi i pszenicy (USDA SR Legacy).',
                'usda_fdc_id' => '174277',
                'usda_source_name' => 'Soy sauce made from soy and wheat (shoyu)',
                'aliases' => [
                    ['name' => 'Sos sojowy', 'locale' => 'pl'],
                    ['name' => 'Soy sauce shoyu', 'locale' => 'en'],
                ],
                'density_g_per_ml' => '1.077822',
                'nutrition' => [
                    'energy_kcal' => '53.0000',
                    'protein_g' => '8.1400',
                    'carbohydrates_g' => '4.9300',
                    'fat_g' => '0.5700',
                ],
                'conversions' => [],
                'dietary' => self::plainPlantDietary([
                    'allergen:soy' => 'present',
                    'allergen:gluten' => 'present',
                    'intolerance:gluten' => 'present',
                ]),
            ],
            'sesame_seeds' => [
                'name' => 'Sezam biały ziarna',
                'description' => 'Całe suszone ziarna sezamu (USDA SR Legacy).',
                'usda_fdc_id' => '170150',
                'usda_source_name' => 'Seeds, sesame seeds, whole, dried',
                'aliases' => [
                    ['name' => 'Nasiona sezamu', 'locale' => 'pl'],
                    ['name' => 'Sesame seeds', 'locale' => 'en'],
                ],
                'density_g_per_ml' => '0.608652',
                'nutrition' => [
                    'energy_kcal' => '573.0000',
                    'protein_g' => '17.7300',
                    'carbohydrates_g' => '23.4500',
                    'fat_g' => '49.6700',
                ],
                'conversions' => [],
                'dietary' => self::plainPlantDietary([
                    'allergen:sesame' => 'present',
                ]),
            ],
            'cottage_cheese' => [
                'name' => 'Twaróg półtłusty / serek wiejski 2%',
                'description' => 'Twarożek o obniżonej zawartości tłuszczu 2% (USDA SR Legacy).',
                'usda_fdc_id' => '172182',
                'usda_source_name' => 'Cheese, cottage, lowfat, 2% milkfat',
                'aliases' => [
                    ['name' => 'Twarożek', 'locale' => 'pl'],
                    ['name' => 'Cottage cheese', 'locale' => 'en'],
                ],
                'density_g_per_ml' => null,
                'nutrition' => [
                    'energy_kcal' => '81.0000',
                    'protein_g' => '10.4500',
                    'carbohydrates_g' => '4.7600',
                    'fat_g' => '2.2700',
                ],
                'conversions' => [],
                'dietary' => self::vegetarianDietary([
                    'allergen:milk' => 'present',
                    'intolerance:lactose' => 'present',
                ]),
            ],
            'wheat_flour' => [
                'name' => 'Mąka pszenna uniwersalna',
                'description' => 'Jasna mąka pszenna uniwersalna (USDA SR Legacy).',
                'usda_fdc_id' => '169761',
                'usda_source_name' => 'Wheat flour, white, all-purpose, unenriched',
                'aliases' => [
                    ['name' => 'Mąka pszenna', 'locale' => 'pl'],
                    ['name' => 'All-purpose wheat flour', 'locale' => 'en'],
                ],
                'density_g_per_ml' => '0.528344',
                'nutrition' => [
                    'energy_kcal' => '364.0000',
                    'protein_g' => '10.3300',
                    'carbohydrates_g' => '76.3100',
                    'fat_g' => '0.9800',
                ],
                'conversions' => [],
                'dietary' => self::plainPlantDietary([
                    'allergen:gluten' => 'present',
                    'intolerance:gluten' => 'present',
                ]),
            ],
            'buckwheat' => [
                'name' => 'Kasza gryczana prażona',
                'description' => 'Sucha kasza gryczana prażona (USDA SR Legacy).',
                'usda_fdc_id' => '170685',
                'usda_source_name' => 'Buckwheat groats, roasted, dry',
                'aliases' => [
                    ['name' => 'Kasza gryczana', 'locale' => 'pl'],
                    ['name' => 'Buckwheat groats', 'locale' => 'en'],
                ],
                'density_g_per_ml' => '0.693187',
                'nutrition' => [
                    'energy_kcal' => '346.0000',
                    'protein_g' => '11.7300',
                    'carbohydrates_g' => '74.9500',
                    'fat_g' => '2.7100',
                ],
                'conversions' => [],
                'dietary' => self::plainPlantDietary(),
            ],
            'mushrooms' => [
                'name' => 'Pieczarki białe',
                'description' => 'Świeże pieczarki białe (USDA SR Legacy).',
                'usda_fdc_id' => '169251',
                'usda_source_name' => 'Mushrooms, white, raw',
                'aliases' => [
                    ['name' => 'Pieczarki', 'locale' => 'pl'],
                    ['name' => 'White mushrooms', 'locale' => 'en'],
                ],
                'density_g_per_ml' => null,
                'nutrition' => [
                    'energy_kcal' => '22.0000',
                    'protein_g' => '3.0900',
                    'carbohydrates_g' => '3.2600',
                    'fat_g' => '0.3400',
                ],
                'conversions' => [],
                'dietary' => self::plainPlantDietary(),
            ],
            'red_lentils' => [
                'name' => 'Soczewica czerwona sucha',
                'description' => 'Suche nasiona soczewicy czerwonej (USDA SR Legacy).',
                'usda_fdc_id' => '174284',
                'usda_source_name' => 'Lentils, pink or red, raw',
                'aliases' => [
                    ['name' => 'Soczewica czerwona', 'locale' => 'pl'],
                    ['name' => 'Red lentils', 'locale' => 'en'],
                ],
                'density_g_per_ml' => '0.811537',
                'nutrition' => [
                    'energy_kcal' => '358.0000',
                    'protein_g' => '23.9100',
                    'carbohydrates_g' => '63.1000',
                    'fat_g' => '2.1700',
                ],
                'conversions' => [],
                'dietary' => self::plainPlantDietary(),
            ],
            'feta' => [
                'name' => 'Ser feta',
                'description' => 'Ser typu feta (USDA SR Legacy).',
                'usda_fdc_id' => '173420',
                'usda_source_name' => 'Cheese, feta',
                'aliases' => [
                    ['name' => 'Feta', 'locale' => 'pl'],
                    ['name' => 'Feta cheese', 'locale' => 'en'],
                ],
                'density_g_per_ml' => null,
                'nutrition' => [
                    'energy_kcal' => '265.0000',
                    'protein_g' => '14.2100',
                    'carbohydrates_g' => '3.8800',
                    'fat_g' => '21.4900',
                ],
                'conversions' => [],
                'dietary' => self::vegetarianDietary([
                    'allergen:milk' => 'present',
                    'intolerance:lactose' => 'present',
                ]),
            ],
            'cucumber' => [
                'name' => 'Ogórek zielony',
                'description' => 'Świeży ogórek ze skórką (USDA SR Legacy).',
                'usda_fdc_id' => '168409',
                'usda_source_name' => 'Cucumber, with peel, raw',
                'aliases' => [
                    ['name' => 'Ogórek świeży', 'locale' => 'pl'],
                    ['name' => 'Cucumber raw', 'locale' => 'en'],
                ],
                'density_g_per_ml' => null,
                'nutrition' => [
                    'energy_kcal' => '15.0000',
                    'protein_g' => '0.6500',
                    'carbohydrates_g' => '3.6300',
                    'fat_g' => '0.1100',
                ],
                'conversions' => [
                    'piece' => '301.000000',
                ],
                'dietary' => self::plainPlantDietary(),
            ],
            'olives' => [
                'name' => 'Oliwki czarne bez pestek',
                'description' => 'Dojrzałe oliwki konserwowe (USDA SR Legacy).',
                'usda_fdc_id' => '169094',
                'usda_source_name' => 'Olives, ripe, canned (small-extra large)',
                'aliases' => [
                    ['name' => 'Oliwki czarne', 'locale' => 'pl'],
                    ['name' => 'Black olives', 'locale' => 'en'],
                ],
                'density_g_per_ml' => null,
                'nutrition' => [
                    'energy_kcal' => '116.0000',
                    'protein_g' => '0.8400',
                    'carbohydrates_g' => '6.0400',
                    'fat_g' => '10.9000',
                ],
                'conversions' => [],
                'dietary' => self::plainPlantDietary(),
            ],
            'tuna' => [
                'name' => 'Tuńczyk w sosie własnym odsączony',
                'description' => 'Tuńczyk z puszki w wodzie, odsączony (USDA SR Legacy).',
                'usda_fdc_id' => '171986',
                'usda_source_name' => 'Fish, tuna, light, canned in water, without salt, drained solids',
                'aliases' => [
                    ['name' => 'Tuńczyk z puszki', 'locale' => 'pl'],
                    ['name' => 'Canned tuna in water', 'locale' => 'en'],
                ],
                'density_g_per_ml' => null,
                'nutrition' => [
                    'energy_kcal' => '116.0000',
                    'protein_g' => '25.5100',
                    'carbohydrates_g' => '0.0000',
                    'fat_g' => '0.8200',
                ],
                'conversions' => [
                    'can' => '165.000000',
                ],
                'dietary' => self::fishDietary(),
            ],
            'sweet_corn' => [
                'name' => 'Kukurydza konserwowa odsączona',
                'description' => 'Kukurydza słodka z puszki bez zalewy (USDA SR Legacy).',
                'usda_fdc_id' => '169214',
                'usda_source_name' => 'Corn, sweet, yellow, canned, whole kernel, drained solids',
                'aliases' => [
                    ['name' => 'Kukurydza z puszki', 'locale' => 'pl'],
                    ['name' => 'Canned sweet corn', 'locale' => 'en'],
                ],
                'density_g_per_ml' => null,
                'nutrition' => [
                    'energy_kcal' => '67.0000',
                    'protein_g' => '2.2900',
                    'carbohydrates_g' => '14.3400',
                    'fat_g' => '1.2200',
                ],
                'conversions' => [],
                'dietary' => self::plainPlantDietary(),
            ],
            'tahini' => [
                'name' => 'Pasta sezamowa tahini',
                'description' => 'Pasta z prażonych ziaren sezamu (USDA SR Legacy).',
                'usda_fdc_id' => '170189',
                'usda_source_name' => 'Seeds, sesame butter, tahini, from roasted and toasted kernels (most common type)',
                'aliases' => [
                    ['name' => 'Tahini', 'locale' => 'pl'],
                    ['name' => 'Sesame tahini', 'locale' => 'en'],
                ],
                'density_g_per_ml' => '1.014421',
                'nutrition' => [
                    'energy_kcal' => '595.0000',
                    'protein_g' => '17.0000',
                    'carbohydrates_g' => '21.1900',
                    'fat_g' => '53.7600',
                ],
                'conversions' => [],
                'dietary' => self::plainPlantDietary([
                    'allergen:sesame' => 'present',
                ]),
            ],
            'lemon_juice' => [
                'name' => 'Sok z cytryny',
                'description' => 'Świeżo wyciśnięty sok z cytryny (USDA SR Legacy).',
                'usda_fdc_id' => '167747',
                'usda_source_name' => 'Lemon juice, raw',
                'aliases' => [
                    ['name' => 'Sok cytrynowy', 'locale' => 'pl'],
                    ['name' => 'Fresh lemon juice', 'locale' => 'en'],
                ],
                'density_g_per_ml' => '1.031328',
                'nutrition' => [
                    'energy_kcal' => '22.0000',
                    'protein_g' => '0.3500',
                    'carbohydrates_g' => '6.9000',
                    'fat_g' => '0.2400',
                ],
                'conversions' => [],
                'dietary' => self::plainPlantDietary(),
            ],
            'dates' => [
                'name' => 'Daktyle suszone Medjool',
                'description' => 'Daktyle suszone bez pestek (USDA SR Legacy).',
                'usda_fdc_id' => '168191',
                'usda_source_name' => 'Dates, medjool',
                'aliases' => [
                    ['name' => 'Daktyle suszone', 'locale' => 'pl'],
                    ['name' => 'Medjool dates', 'locale' => 'en'],
                ],
                'density_g_per_ml' => null,
                'nutrition' => [
                    'energy_kcal' => '277.0000',
                    'protein_g' => '1.8100',
                    'carbohydrates_g' => '74.9700',
                    'fat_g' => '0.1500',
                ],
                'conversions' => [
                    'piece' => '24.000000',
                ],
                'dietary' => self::plainPlantDietary(),
            ],
            'peanut_butter' => [
                'name' => 'Masło orzechowe gładkie 100%',
                'description' => 'Gładkie masło z orzeszków ziemnych bez soli (USDA SR Legacy).',
                'usda_fdc_id' => '172470',
                'usda_source_name' => 'Peanut butter, smooth style, without salt',
                'aliases' => [
                    ['name' => 'Masło orzechowe', 'locale' => 'pl'],
                    ['name' => 'Smooth peanut butter', 'locale' => 'en'],
                ],
                'density_g_per_ml' => '1.090502',
                'nutrition' => [
                    'energy_kcal' => '598.0000',
                    'protein_g' => '22.2100',
                    'carbohydrates_g' => '22.3100',
                    'fat_g' => '51.3600',
                ],
                'conversions' => [],
                'dietary' => self::plainPlantDietary([
                    'allergen:peanuts' => 'present',
                ]),
            ],
            'chia_seeds' => [
                'name' => 'Nasiona chia',
                'description' => 'Suszone nasiona szałwii hiszpańskiej (USDA SR Legacy).',
                'usda_fdc_id' => '170554',
                'usda_source_name' => 'Seeds, chia seeds, dried',
                'aliases' => [
                    ['name' => 'Chia', 'locale' => 'pl'],
                    ['name' => 'Chia seeds', 'locale' => 'en'],
                ],
                'density_g_per_ml' => null,
                'nutrition' => [
                    'energy_kcal' => '486.0000',
                    'protein_g' => '16.5400',
                    'carbohydrates_g' => '42.1200',
                    'fat_g' => '30.7400',
                ],
                'conversions' => [],
                'dietary' => self::plainPlantDietary(),
            ],
            'blueberries' => [
                'name' => 'Borówki amerykańskie',
                'description' => 'Świeże borówki (USDA SR Legacy).',
                'usda_fdc_id' => '171711',
                'usda_source_name' => 'Blueberries, raw',
                'aliases' => [
                    ['name' => 'Borówki świeże', 'locale' => 'pl'],
                    ['name' => 'Fresh blueberries', 'locale' => 'en'],
                ],
                'density_g_per_ml' => null,
                'nutrition' => [
                    'energy_kcal' => '57.0000',
                    'protein_g' => '0.7400',
                    'carbohydrates_g' => '14.4900',
                    'fat_g' => '0.3300',
                ],
                'conversions' => [],
                'dietary' => self::plainPlantDietary(),
            ],
            'honey' => [
                'name' => 'Miód pszczeli',
                'description' => 'Naturalny miód pszczeli (USDA SR Legacy).',
                'usda_fdc_id' => '169640',
                'usda_source_name' => 'Honey',
                'aliases' => [
                    ['name' => 'Miód naturalny', 'locale' => 'pl'],
                    ['name' => 'Natural honey', 'locale' => 'en'],
                ],
                'density_g_per_ml' => '1.432869',
                'nutrition' => [
                    'energy_kcal' => '304.0000',
                    'protein_g' => '0.3000',
                    'carbohydrates_g' => '82.4000',
                    'fat_g' => '0.0000',
                ],
                'conversions' => [],
                'dietary' => self::vegetarianDietary(),
            ],
            'bell_pepper' => [
                'name' => 'Papryka czerwona',
                'description' => 'Świeża papryka czerwona słodka (USDA SR Legacy).',
                'usda_fdc_id' => '170108',
                'usda_source_name' => 'Peppers, sweet, red, raw',
                'aliases' => [
                    ['name' => 'Papryka słodka czerwona', 'locale' => 'pl'],
                    ['name' => 'Red bell pepper', 'locale' => 'en'],
                ],
                'density_g_per_ml' => null,
                'nutrition' => [
                    'energy_kcal' => '26.0000',
                    'protein_g' => '0.9900',
                    'carbohydrates_g' => '6.0300',
                    'fat_g' => '0.3000',
                ],
                'conversions' => [
                    'piece' => '164.000000',
                ],
                'dietary' => self::plainPlantDietary(),
            ],
            'ginger' => [
                'name' => 'Imbir świeży',
                'description' => 'Świeży korzeń imbiru (USDA SR Legacy).',
                'usda_fdc_id' => '169231',
                'usda_source_name' => 'Ginger root, raw',
                'aliases' => [
                    ['name' => 'Korzeń imbiru', 'locale' => 'pl'],
                    ['name' => 'Fresh ginger', 'locale' => 'en'],
                ],
                'density_g_per_ml' => null,
                'nutrition' => [
                    'energy_kcal' => '80.0000',
                    'protein_g' => '1.8200',
                    'carbohydrates_g' => '17.7700',
                    'fat_g' => '0.7500',
                ],
                'conversions' => [],
                'dietary' => self::plainPlantDietary(),
            ],
            'salt' => [
                'name' => 'Sól kuchenna',
                'description' => 'Sól stołowa (USDA SR Legacy — potwierdzone wartości zerowe).',
                'usda_fdc_id' => '173468',
                'usda_source_name' => 'Salt, table',
                'aliases' => [
                    ['name' => 'Sól', 'locale' => 'pl'],
                    ['name' => 'Table salt', 'locale' => 'en'],
                ],
                'density_g_per_ml' => '1.217305',
                'nutrition' => [
                    'energy_kcal' => '0.0000',
                    'protein_g' => '0.0000',
                    'carbohydrates_g' => '0.0000',
                    'fat_g' => '0.0000',
                ],
                'conversions' => [],
                'dietary' => self::plainPlantDietary(),
            ],
            'water' => [
                'name' => 'Woda pitna',
                'description' => 'Woda pitna (USDA SR Legacy — potwierdzone wartości zerowe).',
                'usda_fdc_id' => '173647',
                'usda_source_name' => 'Beverages, water, tap, drinking',
                'aliases' => [
                    ['name' => 'Woda', 'locale' => 'pl'],
                    ['name' => 'Drinking water', 'locale' => 'en'],
                ],
                'density_g_per_ml' => '1.000000',
                'nutrition' => [
                    'energy_kcal' => '0.0000',
                    'protein_g' => '0.0000',
                    'carbohydrates_g' => '0.0000',
                    'fat_g' => '0.0000',
                ],
                'conversions' => [],
                'dietary' => self::plainPlantDietary(),
            ],
            'milk' => [
                'name' => 'Mleko krowie 2%',
                'description' => 'Mleko spożywcze 2% tłuszczu (USDA SR Legacy).',
                'usda_fdc_id' => '170870',
                'usda_source_name' => 'Milk, reduced fat, fluid, 2% milkfat, with added nonfat milk solids and vitamin A and vitamin D',
                'aliases' => [
                    ['name' => 'Mleko 2%', 'locale' => 'pl'],
                    ['name' => '2% milk', 'locale' => 'en'],
                ],
                'density_g_per_ml' => '1.035554',
                'nutrition' => [
                    'energy_kcal' => '51.0000',
                    'protein_g' => '3.4800',
                    'carbohydrates_g' => '4.9700',
                    'fat_g' => '1.9200',
                ],
                'conversions' => [],
                'dietary' => self::vegetarianDietary([
                    'allergen:milk' => 'present',
                    'intolerance:lactose' => 'present',
                ]),
            ],
            'greek_yogurt' => [
                'name' => 'Jogurt grecki naturalny 0%',
                'description' => 'Naturalny jogurt typu greckiego odtłuszczony (USDA SR Legacy).',
                'usda_fdc_id' => '170894',
                'usda_source_name' => "Yogurt, Greek, plain, nonfat (Includes foods for USDA's Food Distribution Program)",
                'aliases' => [
                    ['name' => 'Jogurt grecki naturalny', 'locale' => 'pl'],
                    ['name' => 'Plain Greek yogurt', 'locale' => 'en'],
                ],
                'density_g_per_ml' => '1.030000',
                'nutrition' => [
                    'energy_kcal' => '59.0000',
                    'protein_g' => '10.1900',
                    'carbohydrates_g' => '3.6000',
                    'fat_g' => '0.3900',
                ],
                'conversions' => [],
                'dietary' => self::vegetarianDietary([
                    'allergen:milk' => 'present',
                    'intolerance:lactose' => 'present',
                ]),
            ],

            // --- Manual catalog products for realistic incomplete nutrition & dietary cases ---

            'homemade_veg_broth' => [
                'name' => 'Bulion warzywny domowy z selerem',
                'description' => 'Produkt ręczny z częściowym rekordem wartości odżywczych (brak danych o węglowodanach i tłuszczu) do weryfikacji statusu partial w #48 oraz alergenu selera w #49.',
                'usda_fdc_id' => null,
                'usda_source_name' => null,
                'aliases' => [
                    ['name' => 'Wywar warzywny domowy', 'locale' => 'pl'],
                ],
                'density_g_per_ml' => '1.000000',
                'nutrition' => [
                    'energy_kcal' => '12.0000',
                    'protein_g' => '0.4000',
                    'carbohydrates_g' => null,
                    'fat_g' => null,
                ],
                'conversions' => [],
                'dietary' => self::plainPlantDietary([
                    'allergen:celery' => 'present',
                ]),
            ],
            'homemade_herb_blend' => [
                'name' => 'Mieszanka ziół śródziemnomorskich domowa',
                'description' => 'Produkt ręczny bez danych żywieniowych i bez pełnej klasyfikacji dietetycznej — służy do weryfikacji niekompletnych wyników (#48, #49) bez wstawiania fikcyjnych liczb.',
                'usda_fdc_id' => null,
                'usda_source_name' => null,
                'aliases' => [
                    ['name' => 'Domowa mieszanka ziół', 'locale' => 'pl'],
                ],
                'density_g_per_ml' => null,
                'nutrition' => null,
                'conversions' => [],
                'dietary' => [],
            ],
        ];
    }
}

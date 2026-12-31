<?php

namespace App\Services\ThemealDb;

/**
 * Manually reviewed TheMealDB ingredient names and the USDA SR Legacy product
 * (`fdc_id`) each of them means. Every identifier was checked against the
 * product name of release sr_legacy_2018-04, quoted in the comments.
 *
 * Add a name only when it clearly means one product. Names that could mean
 * several (pepper, coriander, thyme, vegetable oil, salmon, chocolate) are left
 * out on purpose, so that the user picks the product.
 */
final class IngredientNameMap
{
    /**
     * fdc_id => TheMealDB names, lowercase.
     *
     * @var array<int, list<string>>
     */
    private const PRODUCTS = [
        173468 => ['salt'],                                             // Salt, table
        170931 => ['black pepper', 'ground black pepper'],              // Spices, pepper, black
        169230 => ['garlic', 'garlic clove', 'garlic cloves'],          // Garlic, raw
        170000 => ['onion', 'onions', 'red onion', 'red onions'],                                // Onions, raw
        170005 => ['spring onion', 'spring onions', 'scallions'],       // Onions, spring or scallions
        170499 => ['shallot', 'shallots'],                              // Shallots, raw
        169246 => ['leek', 'leeks'],                                    // Leeks, raw
        173410 => ['butter', 'salted butter'],                          // Butter, salted
        173430 => ['unsalted butter'],                                  // Butter, without salt
        171413 => ['olive oil', 'extra virgin olive oil'],              // Oil, olive, salad or cooking
        171025 => ['sunflower oil'],                                    // Oil, sunflower, linoleic
        172336 => ['rapeseed oil', 'canola oil'],                       // Oil, canola
        171016 => ['sesame oil', 'sesame seed oil'],                    // Oil, sesame, salad or cooking
        169655 => ['sugar', 'caster sugar', 'granulated sugar'],        // Sugars, granulated
        168833 => ['brown sugar', 'light brown sugar', 'dark brown sugar'], // Sugars, brown
        169656 => ['icing sugar', 'powdered sugar'],                    // Sugars, powdered
        169640 => ['honey'],                                            // Honey
        169661 => ['maple syrup'],                                      // Syrups, maple
        173647 => ['water', 'cold water', 'warm water', 'boiling water'],                                         // Beverages, water, tap, drinking
        171265 => ['milk', 'whole milk'],                               // Milk, whole, 3.25% milkfat
        170859 => ['double cream', 'heavy cream'],                      // Cream, fluid, heavy whipping
        171257 => ['sour cream'],                                       // Cream, sour, cultured
        171304 => ['greek yogurt', 'greek yoghurt'],                    // Yogurt, Greek, plain, whole milk
        171284 => ['plain yogurt', 'natural yoghurt', 'natural yogurt'], // Yogurt, plain, whole milk
        170848 => ['parmesan', 'parmesan cheese'],                      // Cheese, parmesan, hard
        173414 => ['cheddar cheese'],                                   // Cheese, cheddar
        170845 => ['mozzarella'],                                       // Cheese, mozzarella, whole milk
        173418 => ['cream cheese'],                                     // Cheese, cream
        171287 => ['egg', 'eggs'],                                      // Egg, whole, raw, fresh
        172184 => ['egg yolk', 'egg yolks'],                            // Egg, yolk, raw, fresh
        172183 => ['egg white', 'egg whites'],                          // Egg, white, raw, fresh
        169761 => ['flour', 'plain flour', 'all purpose flour'],        // Wheat flour, white, all-purpose, unenriched
        169698 => ['cornstarch', 'cornflour', 'corn flour'],            // Cornstarch
        172803 => ['baking powder'],                                    // Leavening agents, baking powder
        175040 => ['baking soda', 'bicarbonate of soda'],               // Leavening agents, baking soda
        174928 => ['breadcrumbs'],                                      // Bread, crumbs, dry, grated, plain
        170026 => ['potato', 'potatoes'],                               // Potatoes, flesh and skin, raw
        170393 => ['carrot', 'carrots'],                                // Carrots, raw
        169988 => ['celery'],                                           // Celery, raw
        170457 => ['tomato', 'tomatoes'],                               // Tomatoes, red, ripe, raw
        170459 => ['tomato puree', 'tomato paste'],                     // Tomato products, canned, paste
        170108 => ['red pepper'],                                       // Peppers, sweet, red, raw
        170106 => ['red chilli'],                                       // Peppers, hot chili, red, raw
        169251 => ['mushrooms'],                                        // Mushrooms, white, raw
        168462 => ['spinach'],                                          // Spinach, raw
        168409 => ['cucumber'],                                         // Cucumber, with peel, raw
        169291 => ['zucchini', 'courgette', 'courgettes'],              // Squash, summer, zucchini, raw
        169228 => ['aubergine', 'eggplant', 'egg plants'],              // Eggplant, raw
        171705 => ['avocado'],                                          // Avocados, raw
        173944 => ['banana', 'bananas'],                                // Bananas, raw
        171688 => ['apple', 'apples'],                                  // Apples, raw, with skin
        167746 => ['lemon', 'lemons'],                                  // Lemons, raw, without peel
        167747 => ['lemon juice'],                                      // Lemon juice, raw
        168155 => ['lime', 'limes'],                                    // Limes, raw
        168156 => ['lime juice'],                                       // Lime juice, raw
        170416 => ['parsley'],                                          // Parsley, fresh
        169997 => ['coriander leaves', 'fresh coriander'],              // Coriander (cilantro) leaves, raw
        172232 => ['basil', 'fresh basil'],                             // Basil, fresh
        173470 => ['fresh thyme'],                                      // Thyme, fresh
        170938 => ['dried thyme'],                                      // Spices, thyme, dried
        171328 => ['dried oregano'],                                    // Spices, oregano, dried
        170917 => ['bay leaf', 'bay leaves'],                           // Spices, bay leaf
        169231 => ['ginger'],                                           // Ginger root, raw
        170926 => ['ground ginger'],                                    // Spices, ginger, ground
        171329 => ['paprika'],                                          // Spices, paprika
        171320 => ['ground cinnamon'],                                  // Spices, cinnamon, ground
        170923 => ['ground cumin', 'cumin seeds'],                      // Spices, cumin seed
        170922 => ['ground coriander', 'coriander seeds'],              // Spices, coriander seed
        172231 => ['turmeric', 'ground turmeric'],                      // Spices, turmeric, ground
        171319 => ['chilli powder', 'chili powder'],                    // Spices, chili powder
        171326 => ['nutmeg', 'ground nutmeg'],                          // Spices, nutmeg, ground
        171315 => ['ground allspice'],                                  // Spices, allspice, ground
        173471 => ['vanilla extract'],                                  // Vanilla extract
        169593 => ['cocoa', 'cocoa powder'],                            // Cocoa, dry powder, unsweetened
        174277 => ['soy sauce'],                                        // Soy sauce (shoyu)
        174531 => ['fish sauce'],                                       // Sauce, fish, ready-to-serve
        171009 => ['mayonnaise'],                                       // Salad dressing, mayonnaise, regular
        172240 => ['red wine vinegar'],                                 // Vinegar, red wine
        172241 => ['balsamic vinegar'],                                 // Vinegar, balsamic
        172884 => ['chicken stock'],                                    // Soup, stock, chicken, home-prepared
        172883 => ['beef stock'],                                       // Soup, stock, beef, home-prepared
        170173 => ['coconut milk'],                                     // Nuts, coconut milk, canned
        170567 => ['almonds'],                                          // Nuts, almonds
        170150 => ['sesame seed', 'sesame seeds'],                      // Seeds, sesame seeds, whole, dried
        172420 => ['lentils'],                                          // Lentils, raw
        170016 => ['frozen peas'],                                      // Peas, green, frozen, unprepared
        168277 => ['bacon'],                                            // Pork, cured, bacon, unprepared
        171077 => ['chicken breast', 'chicken breasts'],                // Chicken, breast, meat only, raw
        173627 => ['chicken thighs'],                                   // Chicken, thigh, meat only, raw
        175179 => ['prawns', 'king prawns'],                            // Crustaceans, shrimp, raw
        174837 => ['white wine'],                                       // Alcoholic beverage, wine, table, white
        173190 => ['red wine'],                                         // Alcoholic beverage, wine, table, red
    ];

    /**
     * @return array<string, string> name => fdc_id
     */
    public static function all(): array
    {
        $map = [];

        foreach (self::PRODUCTS as $fdcId => $names) {
            foreach ($names as $name) {
                $map[$name] = (string) $fdcId;
            }
        }

        return $map;
    }
}

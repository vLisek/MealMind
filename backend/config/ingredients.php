<?php

/*
 * Releases of USDA FoodData Central SR Legacy that `ingredients:import-usda`
 * accepts. The CSV files carry no release marker, so a release is identified
 * by the SHA-256 of the three files that are read. `released` (YYYY-MM) orders
 * releases: data from an older one never replaces data from a newer one.
 *
 * See docs/ingredient-catalog.md before adding an entry.
 */
return [
    'usda' => [
        'releases' => [
            'sr_legacy_2018-04' => [
                'released' => '2018-04',
                'files' => [
                    'food.csv' => 'de8b0390058db4f102368c9fbdfde144790b480ff4cb0507c0e060ef99805dee',
                    'food_nutrient.csv' => '6d07e6fc062b09750c4d95112be5a5cdb56a2346efcfd0c96b7a7d705812d4bd',
                    'nutrient.csv' => '466ab9d011094cc1ad8d939b246693988b56817c42d0e40a98820723695c6084',
                ],
            ],
        ],
    ],
];

<?php

namespace Database\Seeders;

use App\Enums\DietaryPropertyType;
use App\Models\DietaryProperty;
use Illuminate\Database\Seeder;

class DietaryPropertySeeder extends Seeder
{
    public function run(): void
    {
        $this->seedType(DietaryPropertyType::Diet, [
            'omnivore' => 'Wszystkożerna',
            'vegetarian' => 'Wegetariańska',
            'vegan' => 'Wegańska',
            'pescatarian' => 'Pescetariańska',
            'flexitarian' => 'Fleksitariańska',
        ]);
        $this->seedType(DietaryPropertyType::Allergen, [
            'peanuts' => 'Orzeszki ziemne',
            'tree_nuts' => 'Orzechy',
            'gluten' => 'Gluten (alergen)',
            'milk' => 'Mleko',
            'eggs' => 'Jaja',
            'soy' => 'Soja',
            'fish' => 'Ryby',
            'crustaceans' => 'Skorupiaki',
            'sesame' => 'Sezam',
            'celery' => 'Seler',
            'mustard' => 'Gorczyca',
            'molluscs' => 'Mięczaki',
            'lupin' => 'Łubin',
            'sulphites' => 'Siarczyny',
        ]);
        $this->seedType(DietaryPropertyType::Intolerance, [
            'lactose' => 'Laktoza',
            'fructose' => 'Fruktoza',
            'gluten' => 'Gluten (nietolerancja)',
            'sorbitol' => 'Sorbitol',
        ]);
        $this->seedType(DietaryPropertyType::Restriction, [
            'pork' => 'Wieprzowina',
            'beef' => 'Wołowina',
            'alcohol' => 'Alkohol',
            'added_sugar' => 'Dodany cukier',
            'processed_food' => 'Żywność wysokoprzetworzona',
        ]);
    }

    /** @param array<string, string> $properties */
    private function seedType(DietaryPropertyType $type, array $properties): void
    {
        foreach ($properties as $code => $name) {
            DietaryProperty::query()->firstOrCreate(
                ['type' => $type, 'code' => $code],
                ['name' => $name],
            );
        }
    }
}

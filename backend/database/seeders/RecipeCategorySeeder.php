<?php

namespace Database\Seeders;

use App\Models\RecipeCategory;
use Illuminate\Database\Seeder;

/**
 * Seeds the baseline shared recipe categories. Idempotent: adds missing slugs
 * without modifying or removing existing rows.
 */
class RecipeCategorySeeder extends Seeder
{
    /**
     * @var list<array{slug: string, name: string, description: string}>
     */
    private const CATEGORIES = [
        [
            'slug' => 'sniadania',
            'name' => 'Śniadania',
            'description' => 'Poranne posiłki na słodko i wytrawnie.',
        ],
        [
            'slug' => 'obiady',
            'name' => 'Obiady',
            'description' => 'Dania główne na co dzień i na specjalne okazje.',
        ],
        [
            'slug' => 'kolacje',
            'name' => 'Kolacje',
            'description' => 'Lekkie i sycące posiłki wieczorne.',
        ],
        [
            'slug' => 'zupy',
            'name' => 'Zupy',
            'description' => 'Zupy tradycyjne, kremy i buliony.',
        ],
        [
            'slug' => 'salatki',
            'name' => 'Sałatki',
            'description' => 'Sałatki warzywne, obiadowe i dodatki.',
        ],
        [
            'slug' => 'przekaski',
            'name' => 'Przekąski',
            'description' => 'Szybkie przekąski między posiłkami.',
        ],
        [
            'slug' => 'desery',
            'name' => 'Desery',
            'description' => 'Wypieki, desery i słodkie dodatki.',
        ],
        [
            'slug' => 'napoje',
            'name' => 'Napoje',
            'description' => 'Koktajle, smoothie i napoje domowe.',
        ],
    ];

    public function run(): void
    {
        foreach (self::CATEGORIES as $category) {
            RecipeCategory::query()->firstOrCreate(
                ['slug' => $category['slug']],
                [
                    'name' => $category['name'],
                    'description' => $category['description'],
                ],
            );
        }
    }
}

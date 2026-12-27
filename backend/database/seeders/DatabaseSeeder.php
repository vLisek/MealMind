<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->call(UnitSeeder::class);
        $this->call(RecipeCategorySeeder::class);
        $this->call(DietaryPropertySeeder::class);

        // User::factory(10)->withProfile()->create();

        User::factory()->withProfile()->create([
            'name' => 'Test User',
            'email' => 'test@example.com',
        ]);
    }
}

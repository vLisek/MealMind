<?php

return [
    'image' => [
        'disk' => env('RECIPE_IMAGES_DISK', 'recipe_images'),
        'max_size_bytes' => 5 * 1024 * 1024, // 5 MB
        'min_width' => 100,
        'min_height' => 100,
        'max_width' => 4096,
        'max_height' => 4096,
        'allowed_mime_types' => [
            'image/jpeg',
            'image/png',
            'image/webp',
        ],
    ],
    'demo' => [
        // Password for local/testing demo accounts created by DemoRecipeSeeder.
        // Never commit real passwords to the repository.
        'seed_password' => env('DEMO_SEED_PASSWORD'),
    ],
];

<?php

use App\Http\Middleware\EnsureLocalApiDocumentation;

return [
    'default' => 'default',

    'documentations' => [
        'default' => [
            'api' => [
                'title' => 'MealMind — REST API',
            ],

            'routes' => [
                'api' => 'api-docs',
                'docs' => 'api-docs/spec',
            ],

            'paths' => [
                'use_absolute_path' => false,
                'swagger_ui_assets_path' => 'vendor/swagger-api/swagger-ui/dist/',
                'docs_json' => 'api-docs.json',
                'docs_yaml' => 'api-docs.yaml',
                'format_to_use_for_docs' => 'json',
                'annotations' => [
                    app_path('OpenApi'),
                ],
            ],
        ],
    ],

    'defaults' => [
        // Protect every documentation route in the group.
        'routes' => [
            'group_options' => [
                'middleware' => [
                    EnsureLocalApiDocumentation::class,
                ],
            ],
            'middleware' => [],
        ],

        'paths' => [
            'docs' => storage_path('api-docs'),
            'views' => resource_path('views/vendor/l5-swagger'),
            'base' => null,
            'excludes' => [],
        ],

        // Generate OpenAPI 3.1 using Swagger-PHP Spec attributes.
        'scanOptions' => [
            'mode' => 'spec',
            'open_api_spec_version' => '3.1.0',
            'plugins' => [],
            'generator_factory' => null,
            'builder_factory' => null,
            'default_processors_configuration' => [
                'cleanup.enabled' => false,
            ],
            'analyser' => null,
            'analysis' => null,
            'processors' => [],
            'pattern' => '*.php',
            'exclude' => [],
        ],

        // Security schemes are declared in App\OpenApi\Api.
        'securityDefinitions' => [
            'securitySchemes' => [],
            'security' => [],
        ],

        'generate_always' => false,
        'generate_yaml_copy' => false,

        'proxy' => false,
        'additional_config_url' => null,
        'operations_sort' => null,
        'validator_url' => null,

        'ui' => [
            'display' => [
                'dark_mode' => false,
                'doc_expansion' => 'none',
                'filter' => true,
            ],

            'authorization' => [
                'persist_authorization' => false,
            ],
        ],

        'constants' => [],
    ],
];

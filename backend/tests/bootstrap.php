<?php

/*
 * Tests must always run against the dedicated test database, whatever the
 * environment contains (.env file, Docker, CI). Variables defined here take
 * precedence because the application does not override existing ones.
 *
 * A cached configuration (php artisan config:cache) would bypass these
 * variables, so the run is aborted when one is present.
 */

$configCache = getenv('APP_CONFIG_CACHE') ?: __DIR__.'/../bootstrap/cache/config.php';

if (is_file($configCache)) {
    fwrite(STDERR, "Tests aborted: cached configuration found at {$configCache}.\n"
        ."Run 'php artisan config:clear' and try again, so the tests cannot use the development database.\n");
    exit(1);
}

require __DIR__.'/../vendor/autoload.php';

foreach ([
    'DB_CONNECTION' => 'pgsql',
    'DB_DATABASE' => 'mealmind_test',
    'DB_URL' => '',
] as $name => $value) {
    putenv("{$name}={$value}");
    $_ENV[$name] = $value;
    $_SERVER[$name] = $value;
}

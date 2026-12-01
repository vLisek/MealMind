<?php

/*
 * Tests must always run against the dedicated test database, whatever the
 * environment contains (.env file, Docker, CI). Variables defined here take
 * precedence because the application does not override existing ones.
 */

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

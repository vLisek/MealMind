<?php

namespace App\Database;

use Illuminate\Database\Migrations\Migrator;

final class DietaryRollbackMigrator extends Migrator
{
    private const DIETARY_MIGRATIONS = [
        '2026_12_27_100000_extend_ingredient_dietary_property_status',
        '2026_12_27_100100_enforce_dietary_assessment_integrity',
        '2026_12_27_100200_create_dietary_assessment_corrections_table',
    ];

    protected function rollbackMigrations(array $migrations, $paths, array $options)
    {
        $connection = $this->resolveConnection(null);
        if (($options['pretend'] ?? false) || $connection->getDriverName() !== 'pgsql'
            || array_intersect(self::DIETARY_MIGRATIONS, array_column($migrations, 'migration'), array_keys($this->getMigrationFiles($paths))) === []) {
            return parent::rollbackMigrations($migrations, $paths, $options);
        }

        // Keep the rollback guard's locks and the migration ledger changes in the same transaction.
        return $connection->transaction(fn () => parent::rollbackMigrations($migrations, $paths, $options));
    }
}

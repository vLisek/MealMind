<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DatabaseConnectionTest extends TestCase
{
    public function test_tests_use_the_postgresql_test_database(): void
    {
        $connection = DB::connection();

        $this->assertSame('pgsql', $connection->getDriverName());
        $this->assertSame('mealmind_test', $connection->getDatabaseName());
        $this->assertSame(
            'mealmind_test',
            DB::selectOne('SELECT current_database() AS name')->name
        );
    }

    public function test_database_connection_is_available(): void
    {
        $this->assertSame(1, (int) DB::selectOne('SELECT 1 AS value')->value);
    }
}

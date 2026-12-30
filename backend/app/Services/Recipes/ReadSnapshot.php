<?php

namespace App\Services\Recipes;

use Closure;
use Illuminate\Support\Facades\DB;

/**
 * Executes a read-only closure against a single PostgreSQL MVCC snapshot.
 *
 * Outside an existing transaction (all production HTTP requests and dedicated
 * concurrency tests), opens a `REPEATABLE READ, READ ONLY` transaction so that
 * authorization checks, pagination counts, primary rows, and eager-loaded
 * relations all observe the exact same committed database version.
 *
 * Inside an already-open outer transaction (e.g. PHPUnit `RefreshDatabase`),
 * PostgreSQL forbids changing transaction isolation mid-transaction, so the
 * closure runs directly within that transaction.
 */
final class ReadSnapshot
{
    /**
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public function run(Closure $callback): mixed
    {
        if (DB::transactionLevel() > 0) {
            return $callback();
        }

        return DB::transaction(static function () use ($callback): mixed {
            DB::statement('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');

            return $callback();
        });
    }
}

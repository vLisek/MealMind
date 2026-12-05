<?php

namespace Tests\Concerns;

use Closure;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

trait AssertsDatabaseRejections
{
    /**
     * Assert that PostgreSQL rejects the given operation (constraint violation).
     *
     * The operation runs inside a nested transaction (savepoint), so the failed
     * statement does not abort the outer RefreshDatabase transaction.
     */
    protected function assertDatabaseRejects(Closure $operation, string $message = ''): void
    {
        try {
            DB::transaction($operation);
        } catch (QueryException) {
            $this->addToAssertionCount(1);

            return;
        }

        $this->fail($message !== '' ? $message : 'Expected PostgreSQL to reject the operation.');
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    protected function rawUserRow(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Raw User',
            'email' => 'raw-'.uniqid().'@example.com',
            'password' => 'not-a-real-hash',
            'created_at' => now(),
            'updated_at' => now(),
        ], $overrides);
    }
}

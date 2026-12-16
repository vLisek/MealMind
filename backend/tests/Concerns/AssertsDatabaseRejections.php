<?php

namespace Tests\Concerns;

use Closure;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

trait AssertsDatabaseRejections
{
    /** CHECK constraint violation. */
    protected const SQLSTATE_CHECK_VIOLATION = '23514';

    /** UNIQUE / PRIMARY KEY violation. */
    protected const SQLSTATE_UNIQUE_VIOLATION = '23505';

    /** FOREIGN KEY violation. */
    protected const SQLSTATE_FOREIGN_KEY_VIOLATION = '23503';

    /** NOT NULL violation. */
    protected const SQLSTATE_NOT_NULL_VIOLATION = '23502';

    /** RESTRICT violation (ON DELETE / ON UPDATE RESTRICT). */
    protected const SQLSTATE_RESTRICT_VIOLATION = '23001';

    /** Numeric value out of range (e.g. Infinity in bounded NUMERIC). */
    protected const SQLSTATE_NUMERIC_VALUE_OUT_OF_RANGE = '22003';

    /**
     * Assert that PostgreSQL rejects the given operation with the expected SQLSTATE.
     *
     * The operation runs inside a nested transaction (savepoint), so the failed
     * statement does not abort the outer RefreshDatabase transaction. Checking
     * the SQLSTATE ensures the rejection comes from the intended constraint
     * type, not from an unrelated error (e.g. a typo in the test data).
     */
    protected function assertDatabaseRejects(Closure $operation, string $sqlState, string $message = ''): void
    {
        try {
            DB::transaction($operation);
        } catch (QueryException $e) {
            $this->assertSame(
                $sqlState,
                (string) $e->getCode(),
                'Rejected with an unexpected SQLSTATE: '.$e->getMessage()
            );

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

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    protected function rawProfileRow(int $userId, array $overrides = []): array
    {
        return array_merge([
            'user_id' => $userId,
            'created_at' => now(),
            'updated_at' => now(),
        ], $overrides);
    }
}

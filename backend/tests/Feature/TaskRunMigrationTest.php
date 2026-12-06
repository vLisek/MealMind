<?php

namespace Tests\Feature;

use App\Models\TaskRun;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\Concerns\AssertsDatabaseRejections;
use Tests\TestCase;

class TaskRunMigrationTest extends TestCase
{
    use AssertsDatabaseRejections;
    use RefreshDatabase;

    private const MIGRATION = 'database/migrations/2026_12_06_100000_add_user_id_to_task_runs_table.php';

    public function test_user_id_column_matches_the_specification(): void
    {
        $column = DB::selectOne(
            "SELECT data_type, is_nullable, column_default
             FROM information_schema.columns
             WHERE table_schema = current_schema()
               AND table_name = 'task_runs' AND column_name = 'user_id'"
        );

        $this->assertNotNull($column);
        $this->assertSame('bigint', $column->data_type);
        $this->assertSame('YES', $column->is_nullable);
        $this->assertNull($column->column_default);
    }

    public function test_foreign_key_references_users_with_cascade(): void
    {
        $fk = DB::selectOne(
            "SELECT confrelid::regclass::text AS target, confdeltype
             FROM pg_constraint
             WHERE conrelid = 'task_runs'::regclass AND contype = 'f'"
        );

        $this->assertNotNull($fk);
        $this->assertSame('users', $fk->target);
        $this->assertSame('c', $fk->confdeltype); // c = ON DELETE CASCADE
    }

    public function test_user_id_is_indexed(): void
    {
        $this->assertTrue(Schema::hasIndex('task_runs', ['user_id']));
    }

    public function test_foreign_key_rejects_a_missing_owner(): void
    {
        $this->assertDatabaseRejects(
            fn () => $this->insertRun(['user_id' => 999999]),
            self::SQLSTATE_FOREIGN_KEY_VIOLATION,
            'A task run for a non-existent user was accepted.'
        );
    }

    public function test_a_run_without_owner_is_still_allowed(): void
    {
        $id = $this->insertRun();

        $this->assertNull(TaskRun::findOrFail($id)->user_id);
    }

    public function test_runs_are_deleted_with_their_owner_but_ownerless_runs_stay(): void
    {
        $user = User::factory()->create();
        $ownerless = $this->insertRun();
        $owned = $this->insertRun(['user_id' => $user->id]);

        $user->delete();

        $this->assertDatabaseMissing('task_runs', ['id' => $owned]);
        $this->assertDatabaseHas('task_runs', ['id' => $ownerless]);
    }

    public function test_owner_is_set_through_the_relation_not_mass_assignment(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();

        $viaRelation = $owner->taskRuns()->create([
            'status' => TaskRun::STATUS_QUEUED,
            'payload' => ['message' => 'Hello'],
        ]);
        $this->assertSame($owner->id, $viaRelation->fresh()->user_id);
        $this->assertTrue($viaRelation->user->is($owner));

        $massAssigned = TaskRun::create([
            'status' => TaskRun::STATUS_QUEUED,
            'payload' => ['message' => 'Hello'],
            'user_id' => $other->id,
        ]);
        $this->assertNull($massAssigned->fresh()->user_id);
    }

    public function test_migration_down_removes_the_column_and_up_restores_it_keeping_data(): void
    {
        $ownerless = $this->insertRun();
        $migration = require base_path(self::MIGRATION);

        $migration->down();

        $this->assertFalse(Schema::hasColumn('task_runs', 'user_id'));
        $this->assertDatabaseHas('task_runs', ['id' => $ownerless]);

        $migration->up();

        $this->assertTrue(Schema::hasColumn('task_runs', 'user_id'));
        $this->assertNull(TaskRun::findOrFail($ownerless)->user_id);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function insertRun(array $overrides = []): string
    {
        $id = (string) Str::uuid();

        DB::table('task_runs')->insert(array_merge([
            'id' => $id,
            'status' => TaskRun::STATUS_QUEUED,
            'payload' => json_encode(['message' => 'Hello']),
            'created_at' => now(),
            'updated_at' => now(),
        ], $overrides));

        return $id;
    }
}

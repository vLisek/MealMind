<?php

namespace Tests\Feature;

use App\Jobs\RunEchoTask;
use App\Models\TaskRun;
use App\Models\User;
use Illuminate\Contracts\Queue\Queue as QueueContract;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Mockery;
use Tests\Concerns\AuthenticatesWithJwt;
use Tests\TestCase;

/**
 * Behaviour of the task endpoints for an authenticated owner. Access
 * control and isolation between users are covered by
 * {@see TaskAuthorizationTest}.
 */
class TaskApiTest extends TestCase
{
    use AuthenticatesWithJwt;
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->configureJwt();
        $this->owner = User::factory()->create();
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function ownedRun(array $attributes): TaskRun
    {
        return $this->owner->taskRuns()->create($attributes);
    }

    public function test_a_failed_dispatch_does_not_leave_an_orphaned_task_run(): void
    {
        // Simulates the queue's own insert (into `jobs`) failing after the
        // task_runs row has already been created in the same request - the
        // transaction wrapping both in TaskController::store() must roll
        // the task_runs insert back too, rather than leaving a "queued"
        // row with no corresponding queued job behind.
        //
        // The bus dispatcher's queue resolver calls Queue::connection(...)
        // and requires the result to be an Illuminate\Contracts\Queue\Queue
        // implementation (it checks `instanceof Queue` before calling
        // push()) - the facade mock itself (a mock of QueueManager) does
        // not satisfy that, so connection() must return a separate mock of
        // the Queue contract for push() to ever be reached.
        $headers = $this->bearer($this->owner);

        $connection = Mockery::mock(QueueContract::class);
        $connection->shouldReceive('push')->once()->andThrow(new \RuntimeException('queue unavailable'));

        Queue::shouldReceive('connection')->once()->andReturn($connection);

        $response = $this->postJson('/api/tasks', ['message' => 'Hello'], $headers);

        $response->assertStatus(500)
            ->assertJsonStructure(['error' => ['code', 'message']])
            ->assertJsonPath('error.code', 'internal_error');

        $this->assertDatabaseCount('task_runs', 0);
    }

    public function test_creating_a_task_validates_the_message(): void
    {
        $response = $this->postJson('/api/tasks', [], $this->bearer($this->owner));

        $response->assertStatus(422)
            ->assertJsonPath('error.code', 'validation_failed')
            ->assertJsonStructure(['error' => ['code', 'message', 'details' => ['message']]]);

        $this->assertSame(0, TaskRun::query()->count());
    }

    public function test_creating_a_task_rejects_a_whitespace_only_message(): void
    {
        $response = $this->postJson('/api/tasks', ['message' => '   '], $this->bearer($this->owner));

        $response->assertStatus(422)
            ->assertJsonStructure(['error' => ['code', 'message', 'details' => ['message']]]);
    }

    public function test_creating_a_task_rejects_a_message_over_1000_characters(): void
    {
        $response = $this->postJson('/api/tasks', ['message' => str_repeat('a', 1001)], $this->bearer($this->owner));

        $response->assertStatus(422)
            ->assertJsonStructure(['error' => ['code', 'message', 'details' => ['message']]]);
    }

    public function test_creating_a_task_queues_a_run_echo_task_job(): void
    {
        Queue::fake();

        $response = $this->postJson('/api/tasks', ['message' => 'Hello'], $this->bearer($this->owner));

        $response->assertStatus(202);

        $taskId = $response->json('data.id');

        $response->assertExactJson([
            'data' => [
                'id' => $taskId,
                'status' => 'queued',
            ],
        ]);

        $this->assertDatabaseHas('task_runs', [
            'id' => $taskId,
            'status' => 'queued',
            'user_id' => $this->owner->id,
        ]);

        $taskRun = TaskRun::findOrFail($taskId);
        $this->assertSame(['message' => 'Hello'], $taskRun->payload);

        Queue::assertPushed(
            RunEchoTask::class,
            fn (RunEchoTask $job): bool => $job->taskRunId === $taskId
        );
    }

    public function test_get_task_returns_queued_state_with_null_result_and_error(): void
    {
        $taskRun = $this->ownedRun([
            'status' => TaskRun::STATUS_QUEUED,
            'payload' => ['message' => 'Hello'],
        ]);

        $response = $this->getJson("/api/tasks/{$taskRun->id}", $this->bearer($this->owner));

        $response->assertStatus(200)
            ->assertJson([
                'data' => [
                    'id' => $taskRun->id,
                    'status' => 'queued',
                    'result' => null,
                    'error' => null,
                    'attempts' => 0,
                ],
            ]);
    }

    public function test_get_task_returns_succeeded_state_with_result(): void
    {
        $taskRun = $this->ownedRun([
            'status' => TaskRun::STATUS_SUCCEEDED,
            'payload' => ['message' => 'Hello'],
            'result' => ['message' => 'Hello'],
            'attempts' => 1,
            'started_at' => now(),
            'finished_at' => now(),
        ]);

        $response = $this->getJson("/api/tasks/{$taskRun->id}", $this->bearer($this->owner));

        $response->assertStatus(200)
            ->assertJson([
                'data' => [
                    'id' => $taskRun->id,
                    'status' => 'succeeded',
                    'result' => ['message' => 'Hello'],
                    'error' => null,
                    'attempts' => 1,
                ],
            ]);
    }

    public function test_get_task_returns_failed_state_with_null_result_and_an_error(): void
    {
        $taskRun = $this->ownedRun([
            'status' => TaskRun::STATUS_FAILED,
            'payload' => ['message' => 'Hello'],
            'error_code' => 'upstream_unavailable',
            'error_message' => 'The Python service is unavailable.',
            'attempts' => 3,
            'started_at' => now(),
            'finished_at' => now(),
        ]);

        $response = $this->getJson("/api/tasks/{$taskRun->id}", $this->bearer($this->owner));

        // A failed task is not a failed HTTP request: still 200.
        $response->assertStatus(200)
            ->assertJson([
                'data' => [
                    'id' => $taskRun->id,
                    'status' => 'failed',
                    'result' => null,
                    'error' => [
                        'code' => 'upstream_unavailable',
                        'message' => 'The Python service is unavailable.',
                    ],
                    'attempts' => 3,
                ],
            ]);
    }

    public function test_get_task_returns_404_for_an_unknown_id(): void
    {
        $response = $this->getJson('/api/tasks/'.(string) Str::uuid(), $this->bearer($this->owner));

        $response->assertStatus(404)
            ->assertJsonPath('error.code', 'not_found');
    }

    public function test_get_task_returns_404_for_a_malformed_id(): void
    {
        $response = $this->getJson('/api/tasks/not-a-uuid', $this->bearer($this->owner));

        $response->assertStatus(404)
            ->assertJsonPath('error.code', 'not_found');
    }
}

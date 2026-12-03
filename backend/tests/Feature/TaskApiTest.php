<?php

namespace Tests\Feature;

use App\Jobs\RunEchoTask;
use App\Models\TaskRun;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\TestCase;

class TaskApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_creating_a_task_validates_the_message(): void
    {
        $response = $this->postJson('/api/tasks', []);

        $response->assertStatus(422)
            ->assertJsonPath('error.code', 'validation_failed')
            ->assertJsonStructure(['error' => ['code', 'message', 'details' => ['message']]]);

        $this->assertSame(0, TaskRun::query()->count());
    }

    public function test_creating_a_task_rejects_a_whitespace_only_message(): void
    {
        $response = $this->postJson('/api/tasks', ['message' => '   ']);

        $response->assertStatus(422)
            ->assertJsonStructure(['error' => ['code', 'message', 'details' => ['message']]]);
    }

    public function test_creating_a_task_rejects_a_message_over_1000_characters(): void
    {
        $response = $this->postJson('/api/tasks', ['message' => str_repeat('a', 1001)]);

        $response->assertStatus(422)
            ->assertJsonStructure(['error' => ['code', 'message', 'details' => ['message']]]);
    }

    public function test_creating_a_task_queues_a_run_echo_task_job(): void
    {
        Queue::fake();

        $response = $this->postJson('/api/tasks', ['message' => 'Hello']);

        $response->assertStatus(202);

        $taskId = $response->json('data.id');

        $response->assertJson([
            'data' => [
                'id' => $taskId,
                'status' => 'queued',
            ],
        ]);

        $this->assertDatabaseHas('task_runs', [
            'id' => $taskId,
            'status' => 'queued',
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
        $taskRun = TaskRun::create([
            'status' => TaskRun::STATUS_QUEUED,
            'payload' => ['message' => 'Hello'],
        ]);

        $response = $this->getJson("/api/tasks/{$taskRun->id}");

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
        $taskRun = TaskRun::create([
            'status' => TaskRun::STATUS_SUCCEEDED,
            'payload' => ['message' => 'Hello'],
            'result' => ['message' => 'Hello'],
            'attempts' => 1,
            'started_at' => now(),
            'finished_at' => now(),
        ]);

        $response = $this->getJson("/api/tasks/{$taskRun->id}");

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
        $taskRun = TaskRun::create([
            'status' => TaskRun::STATUS_FAILED,
            'payload' => ['message' => 'Hello'],
            'error_code' => 'upstream_unavailable',
            'error_message' => 'The Python service is unavailable.',
            'attempts' => 3,
            'started_at' => now(),
            'finished_at' => now(),
        ]);

        $response = $this->getJson("/api/tasks/{$taskRun->id}");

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
        $response = $this->getJson('/api/tasks/'.(string) Str::uuid());

        $response->assertStatus(404)
            ->assertJsonPath('error.code', 'not_found');
    }

    public function test_get_task_returns_404_for_a_malformed_id(): void
    {
        $response = $this->getJson('/api/tasks/not-a-uuid');

        $response->assertStatus(404)
            ->assertJsonPath('error.code', 'not_found');
    }
}

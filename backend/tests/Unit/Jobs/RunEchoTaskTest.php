<?php

namespace Tests\Unit\Jobs;

use App\Exceptions\PythonServiceException;
use App\Jobs\RunEchoTask;
use App\Models\TaskRun;
use App\Services\PythonServiceClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Queue\TimeoutExceededException;
use Illuminate\Support\Str;
use Mockery;
use RuntimeException;
use Tests\TestCase;

class RunEchoTaskTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_successful_call_marks_the_run_succeeded(): void
    {
        $taskRun = TaskRun::create([
            'status' => TaskRun::STATUS_QUEUED,
            'payload' => ['message' => 'Hello'],
        ]);

        $client = Mockery::mock(PythonServiceClient::class);
        $client->shouldReceive('echo')->once()->with('Hello')->andReturn('Hello');

        (new RunEchoTask($taskRun->id))->handle($client);

        $taskRun->refresh();

        $this->assertSame(TaskRun::STATUS_SUCCEEDED, $taskRun->status);
        $this->assertSame(['message' => 'Hello'], $taskRun->result);
        $this->assertNull($taskRun->error_code);
        $this->assertSame(1, $taskRun->attempts);
        $this->assertNotNull($taskRun->started_at);
        $this->assertNotNull($taskRun->finished_at);
    }

    public function test_a_retryable_failure_is_rethrown_without_recording_an_error(): void
    {
        $taskRun = TaskRun::create([
            'status' => TaskRun::STATUS_QUEUED,
            'payload' => ['message' => 'Hello'],
        ]);

        $client = Mockery::mock(PythonServiceClient::class);
        $client->shouldReceive('echo')->once()->andThrow(
            new PythonServiceException('The Python service is unavailable.', 'upstream_unavailable', retryable: true)
        );

        $this->expectException(PythonServiceException::class);

        try {
            (new RunEchoTask($taskRun->id))->handle($client);
        } finally {
            $taskRun->refresh();

            // Still "running" with no error recorded - a failure that will
            // still be retried isn't the task's final state.
            $this->assertSame(TaskRun::STATUS_RUNNING, $taskRun->status);
            $this->assertNull($taskRun->error_code);
            $this->assertSame(1, $taskRun->attempts);
        }
    }

    public function test_a_non_retryable_failure_fails_the_job_immediately(): void
    {
        $taskRun = TaskRun::create([
            'status' => TaskRun::STATUS_QUEUED,
            'payload' => ['message' => 'Hello'],
        ]);

        $client = Mockery::mock(PythonServiceClient::class);
        $client->shouldReceive('echo')->once()->andThrow(
            new PythonServiceException('The Python service returned an unexpected HTTP 400.', 'upstream_error', retryable: false)
        );

        $job = (new RunEchoTask($taskRun->id))->withFakeQueueInteractions();
        $job->handle($client);

        $job->assertFailed();

        // handle() itself only delegates to fail() - it never writes the
        // terminal state directly, so the row is still "running" here.
        $this->assertSame(TaskRun::STATUS_RUNNING, $taskRun->refresh()->status);
    }

    public function test_failed_records_the_error_from_a_python_service_exception(): void
    {
        $taskRun = TaskRun::create([
            'status' => TaskRun::STATUS_RUNNING,
            'payload' => ['message' => 'Hello'],
            'attempts' => 3,
            'started_at' => now(),
        ]);

        $exception = new PythonServiceException('The Python service is unavailable.', 'upstream_unavailable', retryable: true);

        (new RunEchoTask($taskRun->id))->failed($exception);

        $taskRun->refresh();

        $this->assertSame(TaskRun::STATUS_FAILED, $taskRun->status);
        $this->assertSame('upstream_unavailable', $taskRun->error_code);
        $this->assertSame('The Python service is unavailable.', $taskRun->error_message);
        $this->assertNotNull($taskRun->finished_at);
    }

    public function test_failed_records_an_upstream_timeout_for_a_hard_job_timeout(): void
    {
        $taskRun = TaskRun::create([
            'status' => TaskRun::STATUS_RUNNING,
            'payload' => ['message' => 'Hello'],
            'attempts' => 1,
            'started_at' => now(),
        ]);

        (new RunEchoTask($taskRun->id))->failed(new TimeoutExceededException('timed out'));

        $taskRun->refresh();

        $this->assertSame(TaskRun::STATUS_FAILED, $taskRun->status);
        $this->assertSame('upstream_timeout', $taskRun->error_code);
    }

    public function test_failed_never_overwrites_an_already_terminal_run(): void
    {
        $taskRun = TaskRun::create([
            'status' => TaskRun::STATUS_SUCCEEDED,
            'payload' => ['message' => 'Hello'],
            'result' => ['message' => 'Hello'],
            'attempts' => 1,
            'started_at' => now(),
            'finished_at' => now(),
        ]);

        (new RunEchoTask($taskRun->id))->failed(new RuntimeException('late duplicate delivery'));

        $taskRun->refresh();

        $this->assertSame(TaskRun::STATUS_SUCCEEDED, $taskRun->status);
        $this->assertNull($taskRun->error_code);
    }

    public function test_handle_is_a_no_op_for_a_duplicate_delivery_of_a_finished_run(): void
    {
        $taskRun = TaskRun::create([
            'status' => TaskRun::STATUS_SUCCEEDED,
            'payload' => ['message' => 'Hello'],
            'result' => ['message' => 'Hello'],
            'attempts' => 1,
            'started_at' => now(),
            'finished_at' => now(),
        ]);

        $client = Mockery::mock(PythonServiceClient::class);
        $client->shouldNotReceive('echo');

        (new RunEchoTask($taskRun->id))->handle($client);

        $this->assertSame(TaskRun::STATUS_SUCCEEDED, $taskRun->refresh()->status);
    }

    public function test_handle_is_a_no_op_when_the_task_run_no_longer_exists(): void
    {
        $client = Mockery::mock(PythonServiceClient::class);
        $client->shouldNotReceive('echo');

        // Does not throw, even though the row was never created.
        (new RunEchoTask((string) Str::uuid()))->handle($client);

        $this->assertTrue(true);
    }
}

<?php

namespace App\Jobs;

use App\Exceptions\PythonServiceException;
use App\Models\TaskRun;
use App\Services\PythonServiceClient;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\Backoff;
use Illuminate\Queue\Attributes\Timeout;
use Illuminate\Queue\Attributes\Tries;
use Illuminate\Queue\TimeoutExceededException;
use Throwable;

/**
 * Runs the demo "echo" task (#9) against the Python service and records its
 * outcome on the corresponding {@see TaskRun} row.
 *
 * Retry policy: up to 3 attempts total, waiting 5s then 15s between them,
 * and each attempt killed if it runs longer than 30s. A transient failure
 * (upstream_unavailable / upstream_timeout, or a 5xx upstream_error) is
 * rethrown so the queue worker retries it per the policy above; a
 * non-retryable failure (a malformed response, or a 4xx/unexpected status
 * from the upstream call) fails the task immediately via $this->fail()
 * instead of burning the remaining attempts on a call that would only fail
 * the same way again.
 */
#[Tries(3)]
#[Backoff([5, 15])]
#[Timeout(30)]
class RunEchoTask implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly string $taskRunId)
    {
        //
    }

    public function handle(PythonServiceClient $client): void
    {
        $taskRun = TaskRun::find($this->taskRunId);

        // The row may be gone, or (queue delivery is at-least-once, not
        // exactly-once) this may be a duplicate/late delivery of a run
        // that has already finished - either way, there is nothing to do.
        if ($taskRun === null || $taskRun->isTerminal()) {
            return;
        }

        $taskRun->forceFill([
            'status' => TaskRun::STATUS_RUNNING,
            'started_at' => $taskRun->started_at ?? now(),
            'attempts' => $this->attempts(),
        ])->save();

        try {
            $echoed = $client->echo($taskRun->payload['message'] ?? '');
        } catch (PythonServiceException $e) {
            if (! $e->retryable) {
                $this->fail($e);

                return;
            }

            // Leave status/error untouched - a failure that will still be
            // retried isn't the task's final state, so GET /api/tasks/{id}
            // must keep reporting "running" with a null error until every
            // attempt is spent. Rethrowing lets the queue worker apply the
            // #[Backoff] delay and retry, or call failed() once #[Tries]
            // is exhausted.
            throw $e;
        }

        // Re-check before writing the terminal state: a duplicate delivery
        // of this same attempt could have already resolved this run.
        if ($taskRun->fresh()?->isTerminal()) {
            return;
        }

        $taskRun->forceFill([
            'status' => TaskRun::STATUS_SUCCEEDED,
            'result' => ['message' => $echoed],
            'finished_at' => now(),
        ])->save();
    }

    /**
     * Called by the queue worker once retries are exhausted or the job is
     * killed for exceeding #[Timeout(30)], and directly by handle() above
     * for a non-retryable failure. The single place that writes the
     * "failed" terminal state, so it never overwrites a run that some
     * other delivery has already resolved.
     */
    public function failed(?Throwable $exception): void
    {
        $taskRun = TaskRun::find($this->taskRunId);

        if ($taskRun === null || $taskRun->isTerminal()) {
            return;
        }

        [$errorCode, $errorMessage] = match (true) {
            $exception instanceof PythonServiceException => [$exception->errorCode, $exception->getMessage()],
            $exception instanceof TimeoutExceededException => ['upstream_timeout', 'The task did not finish within the allotted time.'],
            default => ['upstream_error', 'The task failed unexpectedly.'],
        };

        $taskRun->forceFill([
            'status' => TaskRun::STATUS_FAILED,
            'error_code' => $errorCode,
            'error_message' => $errorMessage,
            'finished_at' => now(),
        ])->save();
    }
}

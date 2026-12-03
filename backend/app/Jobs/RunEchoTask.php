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
 *
 * `#[Timeout(30)]` is only enforced when the queue worker runs the
 * continuous `queue:work` loop (`Worker::daemon()`): that is the only code
 * path that registers the SIGALRM-based timeout handler reading this job's
 * own timeout. `queue:work --once` (what `queue:listen` runs per job
 * internally) never registers it, so the attribute would silently do
 * nothing there - see `docker-compose.yaml` (`queue-worker` service) and
 * `backend/README.md` ("Queue Worker") for how the worker is configured
 * and what happens when the hard timeout actually fires.
 *
 * Every write to this row that can resolve it (the queued->running
 * transition, the succeeded result, and {@see failed()}) is a single
 * conditional SQL UPDATE guarded by `WHERE status NOT IN (<terminal>)`,
 * never a read-modify-write of an Eloquent instance. That makes each write
 * atomic against a concurrent/duplicate delivery of the same task run: the
 * database - not a PHP-level check-then-save - decides whether the row is
 * still open to update, so there is no window in which two deliveries could
 * both pass a terminal-state check and then race to overwrite each other's
 * result.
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

        $movedToRunning = TaskRun::whereKey($this->taskRunId)
            ->whereNotIn('status', TaskRun::TERMINAL_STATUSES)
            ->update([
                'status' => TaskRun::STATUS_RUNNING,
                'attempts' => $this->attempts(),
                'started_at' => $taskRun->started_at ?? now(),
            ]);

        if ($movedToRunning === 0) {
            // Resolved by a concurrent/duplicate delivery between the
            // find() above and this conditional update.
            return;
        }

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

        // Conditional update, not a read-modify-write: a duplicate delivery
        // of this same attempt (or a failed() call from another delivery)
        // could have already resolved this run since the check above.
        TaskRun::whereKey($this->taskRunId)
            ->whereNotIn('status', TaskRun::TERMINAL_STATUSES)
            ->update([
                'status' => TaskRun::STATUS_SUCCEEDED,
                // Bypassing the model's `array` cast (it only applies when
                // writing through an Eloquent instance's save()), so the
                // JSON encoding has to happen explicitly here.
                'result' => json_encode(['message' => $echoed]),
                'finished_at' => now(),
            ]);
    }

    /**
     * Called by the queue worker once retries are exhausted or the job is
     * killed for exceeding #[Timeout(30)], and directly by handle() above
     * for a non-retryable failure. The single place that writes the
     * "failed" terminal state - the conditional UPDATE below is a no-op
     * (0 rows affected) if the row is already gone or already terminal,
     * so it never overwrites a run that some other delivery has already
     * resolved.
     */
    public function failed(?Throwable $exception): void
    {
        [$errorCode, $errorMessage] = match (true) {
            $exception instanceof PythonServiceException => [$exception->errorCode, $exception->getMessage()],
            $exception instanceof TimeoutExceededException => ['upstream_timeout', 'The task did not finish within the allotted time.'],
            default => ['upstream_error', 'The task failed unexpectedly.'],
        };

        TaskRun::whereKey($this->taskRunId)
            ->whereNotIn('status', TaskRun::TERMINAL_STATUSES)
            ->update([
                'status' => TaskRun::STATUS_FAILED,
                'error_code' => $errorCode,
                'error_message' => $errorMessage,
                'finished_at' => now(),
            ]);
    }
}

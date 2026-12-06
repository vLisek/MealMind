<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreTaskRequest;
use App\Http\Resources\TaskRunResource;
use App\Jobs\RunEchoTask;
use App\Models\TaskRun;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class TaskController extends Controller
{
    /**
     * POST /api/tasks - queue a new demo echo task run.
     */
    public function store(StoreTaskRequest $request): JsonResponse
    {
        // The task_runs insert and the queue dispatch (an insert into the
        // "database" queue driver's own `jobs` table - config/queue.php's
        // "database" connection resolves to the same default connection as
        // Eloquent here) run on one connection inside one transaction, so
        // they commit or roll back together: there is no window in which a
        // "queued" task_runs row exists without a matching queued job, or a
        // job exists for a task_runs row that was never actually committed.
        // If dispatch() throws, the transaction rolls back the task_runs
        // insert too and the exception propagates to the global API error
        // handler (bootstrap/app.php), which renders it as a safe 500
        // "internal_error" envelope - no row is left behind pretending a
        // task is running.
        $taskRun = DB::transaction(function () use ($request) {
            // The owner comes from the authenticated identity only, via the
            // relation (user_id is not mass-assignable and is never read
            // from the request body).
            $taskRun = $request->user()->taskRuns()->create([
                'status' => TaskRun::STATUS_QUEUED,
                'payload' => ['message' => $request->validated('message')],
            ]);

            // Dispatched with the UUID, not the model instance, so the job
            // always re-reads the current row from the database when it
            // runs instead of working off a snapshot taken at dispatch
            // time.
            RunEchoTask::dispatch($taskRun->id);

            return $taskRun;
        });

        return response()->json([
            'data' => [
                'id' => $taskRun->id,
                'status' => $taskRun->status,
            ],
        ], 202);
    }

    /**
     * GET /api/tasks/{task} - current state of a task run.
     *
     * {@see TaskRun} implicit route-model binding: a malformed or unknown
     * UUID simply matches no row, so it falls through to the same
     * ModelNotFoundException -> 404 "not_found" handling as any other
     * missing resource (see bootstrap/app.php).
     */
    public function show(TaskRun $task): TaskRunResource
    {
        // Someone else's run and a historical run without an owner are both
        // answered with the same 404 as an unknown UUID (see TaskRunPolicy).
        Gate::authorize('view', $task);

        return new TaskRunResource($task);
    }
}

<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreTaskRequest;
use App\Http\Resources\TaskRunResource;
use App\Jobs\RunEchoTask;
use App\Models\TaskRun;
use Illuminate\Http\JsonResponse;

class TaskController extends Controller
{
    /**
     * POST /api/tasks - queue a new demo echo task run.
     */
    public function store(StoreTaskRequest $request): JsonResponse
    {
        $taskRun = TaskRun::create([
            'status' => TaskRun::STATUS_QUEUED,
            'payload' => ['message' => $request->validated('message')],
        ]);

        // Dispatched with the UUID, not the model instance, so the job
        // always re-reads the current row from the database when it runs
        // instead of working off a snapshot taken at dispatch time.
        RunEchoTask::dispatch($taskRun->id);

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
        return new TaskRunResource($task);
    }
}

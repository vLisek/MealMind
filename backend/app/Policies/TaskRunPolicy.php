<?php

namespace App\Policies;

use App\Models\TaskRun;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * Ownership rules for asynchronous task runs (#24).
 *
 * There is deliberately no `before()` hook and no role check here: an
 * administrator is subject to exactly the same ownership rule as any other
 * user. A run that belongs to somebody else, and a historical run without an
 * owner, are both reported as "not found" so the API never reveals whether a
 * given UUID exists.
 */
class TaskRunPolicy
{
    /**
     * Any authenticated user may queue a task; the owner is always the
     * authenticated user (set by the controller, never taken from input).
     */
    public function create(User $user): bool
    {
        return true;
    }

    public function view(User $user, TaskRun $taskRun): Response
    {
        if ($taskRun->user_id !== null && $taskRun->user_id === $user->id) {
            return Response::allow();
        }

        return Response::denyAsNotFound();
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An asynchronous demo task run (currently only the echo task from #9).
 *
 * The UUID primary key is generated client-side (via HasUuids) so the
 * controller can hand the id to the queued job without needing the full
 * model instance, and so the id is already known before the job even runs.
 */
#[Fillable(['id', 'status', 'payload', 'result', 'error_code', 'error_message', 'attempts', 'started_at', 'finished_at'])]
class TaskRun extends Model
{
    use HasUuids;

    public const STATUS_QUEUED = 'queued';

    public const STATUS_RUNNING = 'running';

    public const STATUS_SUCCEEDED = 'succeeded';

    public const STATUS_FAILED = 'failed';

    /**
     * Statuses after which a task run is finished and must never be
     * overwritten by a late or duplicate queue job attempt (the queue's
     * delivery semantics are "at least once", not "exactly once").
     */
    public const TERMINAL_STATUSES = [self::STATUS_SUCCEEDED, self::STATUS_FAILED];

    protected $keyType = 'string';

    public $incrementing = false;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'result' => 'array',
            'user_id' => 'integer',
            'attempts' => 'integer',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    /**
     * The owner of the run. Null for historical (M01) runs. `user_id` is not
     * mass-assignable: the owner is set only through the relation
     * (`$user->taskRuns()->create(...)`), never from request data.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isTerminal(): bool
    {
        return in_array($this->status, self::TERMINAL_STATUSES, true);
    }
}

<?php

namespace App\Http\Resources;

use App\Models\TaskRun;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin TaskRun
 */
class TaskRunResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'status' => $this->status,
            // Null for queued/running, and for a failed run (the failure
            // detail lives in "error" instead); populated only on success.
            'result' => $this->result,
            'error' => $this->error_code !== null
                ? [
                    'code' => $this->error_code,
                    'message' => $this->error_message,
                ]
                : null,
            'attempts' => $this->attempts,
            'created_at' => $this->created_at?->toJSON(),
            'updated_at' => $this->updated_at?->toJSON(),
            'started_at' => $this->started_at?->toJSON(),
            'finished_at' => $this->finished_at?->toJSON(),
        ];
    }
}

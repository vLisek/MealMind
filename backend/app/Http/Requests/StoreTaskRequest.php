<?php

namespace App\Http\Requests;

use App\Models\TaskRun;
use Illuminate\Foundation\Http\FormRequest;

class StoreTaskRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null
            && $this->user()->can('create', TaskRun::class);
    }

    /**
     * The global TrimStrings + ConvertEmptyStringsToNull middleware already
     * turns a whitespace-only "message" into null before validation runs,
     * so "required" alone is enough to reject it - no separate blank check
     * is needed here (mirrors the python-service /echo endpoint's contract).
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'message' => ['required', 'string', 'max:1000'],
        ];
    }
}

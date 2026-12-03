<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreTaskRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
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

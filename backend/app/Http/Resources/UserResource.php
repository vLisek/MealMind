<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class UserResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'role' => $this->role->value,
            // Only a confirmed configuration counts; a pending setup does not.
            'two_factor_enabled' => $this->resource->twoFactor()
                ->whereNotNull('confirmed_at')
                ->exists(),
        ];
    }
}

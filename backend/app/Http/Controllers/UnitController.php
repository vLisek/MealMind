<?php

namespace App\Http\Controllers;

use App\Http\Requests\IndexUnitsRequest;
use App\Http\Resources\UnitResource;
use App\Models\Unit;
use Illuminate\Http\JsonResponse;

class UnitController extends Controller
{
    public function index(IndexUnitsRequest $request): JsonResponse
    {
        $dimension = $request->validated('dimension');

        $units = Unit::query()
            ->where('is_active', true)
            ->when(is_string($dimension), fn ($query) => $query->where('dimension', $dimension))
            ->orderBy('dimension')
            ->orderByDesc('is_base')
            ->orderBy('name')
            ->orderBy('id')
            ->get();

        return response()->json([
            'data' => [
                'items' => UnitResource::collection($units)->resolve($request),
            ],
        ]);
    }
}

<?php

namespace App\Http\Controllers;

use App\Enums\RecipeSource;
use App\Http\Requests\SearchThemealdbRequest;
use App\Http\Requests\StoreRecipeImportRequest;
use App\Jobs\ImportThemealdbRecipe;
use App\Models\Recipe;
use App\Models\TaskRun;
use App\Services\ThemealDb\MealData;
use App\Services\ThemealDb\RecipeCopier;
use App\Services\ThemealDb\TheMealDbClient;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class RecipeImportController extends Controller
{
    private const SEARCH_CACHE_SECONDS = 600;

    /** After this long a queued run no longer blocks a new request. */
    private const ACTIVE_RUN_MINUTES = 5;

    /**
     * GET /api/themealdb/meals - recipes of the external source matching a
     * name, with the ids of the local catalog recipe and of the caller's copy.
     */
    public function search(SearchThemealdbRequest $request, TheMealDbClient $client): JsonResponse
    {
        $query = mb_strtolower($request->validated('q'));

        // Plain arrays only: the cache does not restore objects.
        $meals = Cache::remember(
            'themealdb:search:'.hash('sha256', $query),
            self::SEARCH_CACHE_SECONDS,
            fn (): array => array_map(static fn (MealData $meal): array => [
                'external_id' => $meal->externalId,
                'title' => $meal->title,
                'category' => $meal->category,
                'area' => $meal->area,
            ], $client->searchByName($query)->meals),
        );

        $ids = array_column($meals, 'external_id');
        $local = Recipe::query()
            ->where('source', RecipeSource::TheMealDb->value)
            ->whereIn('external_id', $ids)
            ->where(fn ($recipes) => $recipes
                ->where('owner_type', 'system')
                ->orWhere('user_id', $request->user()->id))
            ->get(['id', 'owner_type', 'external_id']);

        $catalog = $local->where('owner_type.value', 'system')->pluck('id', 'external_id');
        $mine = $local->where('owner_type.value', 'user')->pluck('id', 'external_id');

        return response()->json([
            'data' => [
                'items' => array_map(static fn (array $meal): array => $meal + [
                    'catalog_recipe_id' => $catalog->get($meal['external_id']),
                    'my_recipe_id' => $mine->get($meal['external_id']),
                ], $meals),
            ],
        ])->header('Cache-Control', 'no-store');
    }

    /**
     * POST /api/recipe-imports - 200 with the existing copy, otherwise 202 with
     * a task run to poll at GET /api/tasks/{id}.
     */
    public function store(StoreRecipeImportRequest $request, RecipeCopier $copier): JsonResponse
    {
        $user = $request->user();
        $externalId = $request->validated('external_id');
        $copy = $copier->findCopy($user, RecipeSource::TheMealDb->value, $externalId);

        if ($copy !== null) {
            return response()->json(['data' => ['recipe_id' => $copy->id, 'already_exists' => true]])
                ->header('Cache-Control', 'no-store');
        }

        // Record and job are committed together (see TaskController). The lock
        // lets repeated clicks share one run.
        $taskRun = DB::transaction(function () use ($user, $externalId): TaskRun {
            DB::select('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', ["themealdb-request:{$user->id}:{$externalId}"]);

            $active = $user->taskRuns()
                ->whereNotIn('status', TaskRun::TERMINAL_STATUSES)
                ->where('payload->type', ImportThemealdbRecipe::TYPE)
                ->where('payload->external_id', $externalId)
                ->where('created_at', '>=', now()->subMinutes(self::ACTIVE_RUN_MINUTES))
                ->first();

            if ($active !== null) {
                return $active;
            }

            $taskRun = $user->taskRuns()->create([
                'status' => TaskRun::STATUS_QUEUED,
                'payload' => ['type' => ImportThemealdbRecipe::TYPE, 'external_id' => $externalId],
            ]);

            ImportThemealdbRecipe::dispatch($taskRun->id);

            return $taskRun;
        });

        return response()->json(['data' => ['id' => $taskRun->id, 'status' => $taskRun->status]], 202)
            ->header('Cache-Control', 'no-store');
    }
}

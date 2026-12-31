<?php

namespace App\Jobs;

use App\Enums\RecipeSource;
use App\Exceptions\TheMealDbException;
use App\Models\TaskRun;
use App\Services\ThemealDb\RecipeCopier;
use App\Services\ThemealDb\RecipeImageImporter;
use App\Services\ThemealDb\RecipeImporter;
use App\Services\ThemealDb\TheMealDbClient;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\Backoff;
use Illuminate\Queue\Attributes\Timeout;
use Illuminate\Queue\Attributes\Tries;
use Illuminate\Queue\TimeoutExceededException;
use Throwable;

/**
 * Adds one TheMealDB recipe to the cookbook of the task owner (#52), importing
 * the catalog recipe first when it is missing.
 *
 * Every step is safe to repeat: the catalog recipe and the copy are each
 * created at most once, so a retry or a duplicate delivery changes nothing.
 * Task state is written with conditional updates, as in {@see RunEchoTask}.
 * The timeout stays below the queue's retry_after of 90 seconds.
 */
#[Tries(3)]
#[Backoff([5, 20])]
#[Timeout(60)]
class ImportThemealdbRecipe implements ShouldQueue
{
    use Queueable;

    public const TYPE = 'recipe_import';

    public function __construct(public readonly string $taskRunId) {}

    public function handle(
        TheMealDbClient $client,
        RecipeImporter $importer,
        RecipeImageImporter $images,
        RecipeCopier $copier,
    ): void {
        $taskRun = TaskRun::find($this->taskRunId);

        if ($taskRun === null || $taskRun->isTerminal()) {
            return;
        }

        $running = TaskRun::whereKey($this->taskRunId)
            ->whereNotIn('status', TaskRun::TERMINAL_STATUSES)
            ->update([
                'status' => TaskRun::STATUS_RUNNING,
                'attempts' => $this->attempts(),
                'started_at' => $taskRun->started_at ?? now(),
            ]);

        $user = $taskRun->user;
        $externalId = $taskRun->payload['external_id'] ?? null;

        if ($running === 0 || $user === null || ! is_string($externalId)) {
            return;
        }

        try {
            $copy = $copier->findCopy($user, RecipeSource::TheMealDb->value, $externalId);
            $existed = $copy !== null;

            if (! $existed) {
                $catalog = $importer->findCatalog($externalId);

                if ($catalog === null) {
                    $meal = $client->lookup($externalId)
                        ?? throw new TheMealDbException('TheMealDB has no recipe with this id.', 'not_found');
                    $catalog = $importer->import($meal)['recipe'];
                }

                $images->attach($catalog);
                ['recipe' => $copy, 'existed' => $existed] = $copier->copy($user, $catalog);
            }
        } catch (TheMealDbException $e) {
            if (! $e->retryable) {
                $this->fail($e);

                return;
            }

            throw $e;
        }

        TaskRun::whereKey($this->taskRunId)
            ->whereNotIn('status', TaskRun::TERMINAL_STATUSES)
            ->update([
                'status' => TaskRun::STATUS_SUCCEEDED,
                'result' => json_encode(['recipe_id' => $copy->id, 'already_exists' => $existed]),
                'finished_at' => now(),
            ]);
    }

    public function failed(?Throwable $exception): void
    {
        [$errorCode, $errorMessage] = match (true) {
            $exception instanceof TheMealDbException => [$exception->errorCode, $exception->getMessage()],
            $exception instanceof TimeoutExceededException => ['upstream_timeout', 'The import did not finish within the allotted time.'],
            default => ['internal_error', 'The import failed unexpectedly.'],
        };

        TaskRun::whereKey($this->taskRunId)
            ->whereNotIn('status', TaskRun::TERMINAL_STATUSES)
            ->update([
                'status' => TaskRun::STATUS_FAILED,
                'error_code' => $errorCode,
                'error_message' => $errorMessage,
                'finished_at' => now(),
            ]);
    }
}

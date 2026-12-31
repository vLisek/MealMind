<?php

namespace App\Services\ThemealDb;

/**
 * Result of a list request: usable records and reasons for the rejected ones.
 */
final readonly class MealBatch
{
    /**
     * @param  list<MealData>  $meals
     * @param  list<string>  $rejected
     */
    public function __construct(
        public array $meals,
        public array $rejected,
    ) {}
}

<?php

namespace App\Services\Ingredients\Usda;

/**
 * What happened (or, in a dry run, would happen) to one valid record. The
 * main categories are disjoint; `$manualProtected` may accompany any of them.
 */
final class ImportOutcome
{
    public const CREATED = 'created';

    public const UPDATED = 'updated';

    public const UNCHANGED = 'unchanged';

    public const SKIPPED = 'skipped';

    public function __construct(
        public readonly string $category,
        public readonly bool $manualProtected = false,
    ) {}
}

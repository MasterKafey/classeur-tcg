<?php

declare(strict_types=1);

namespace App\Collection\Application\Query;

/**
 * The latest batches of the user, newest first (limit from 1 to 50).
 */
final readonly class ListBatches
{
    public const DEFAULT_LIMIT = 20;
    public const MAX_LIMIT = 50;

    public function __construct(
        public string $userId,
        public int $limit,
    ) {
    }
}

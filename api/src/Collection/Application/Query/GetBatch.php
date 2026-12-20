<?php

declare(strict_types=1);

namespace App\Collection\Application\Query;

use App\Collection\Domain\BatchId;

/**
 * One batch of the user, as the history shows it.
 */
final readonly class GetBatch
{
    public function __construct(
        public string $userId,
        public BatchId $batchId,
    ) {
    }
}

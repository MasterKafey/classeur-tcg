<?php

declare(strict_types=1);

namespace App\Collection\Application\Command;

use App\Collection\Domain\BatchId;

/**
 * The batch a write answers with: the one it created, or, when its client request identifier was already
 * recorded (replayed), the batch recorded then (always of the same kind).
 */
final readonly class BatchRecorded
{
    public function __construct(
        public BatchId $batchId,
        public bool $replayed,
    ) {
    }
}

<?php

declare(strict_types=1);

namespace App\Collection\Application\Command;

use App\Collection\Domain\BatchId;

final readonly class UndoBatch
{
    public function __construct(
        public string $userId,
        public BatchId $batchId,
    ) {
    }
}

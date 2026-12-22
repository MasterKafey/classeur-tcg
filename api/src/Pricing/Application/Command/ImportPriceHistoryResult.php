<?php

declare(strict_types=1);

namespace App\Pricing\Application\Command;

final readonly class ImportPriceHistoryResult
{
    public function __construct(
        public int $inserted,
        public int $skippedExisting,
    ) {
    }
}

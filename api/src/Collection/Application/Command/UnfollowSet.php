<?php

declare(strict_types=1);

namespace App\Collection\Application\Command;

final readonly class UnfollowSet
{
    public function __construct(
        public string $userId,
        public string $setId,
    ) {
    }
}

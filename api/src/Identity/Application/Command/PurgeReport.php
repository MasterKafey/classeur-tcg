<?php

declare(strict_types=1);

namespace App\Identity\Application\Command;

final readonly class PurgeReport
{
    public function __construct(
        public int $expiredTokens,
        public int $unconfirmedAccounts,
    ) {
    }
}

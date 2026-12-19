<?php

declare(strict_types=1);

namespace App\Catalog\Application\Command;

/**
 * What SyncSetList did, returned through the command bus (the console command prints it).
 */
final readonly class SyncSetListResult
{
    public function __construct(
        public int $created,
        public int $updated,
        public int $unchanged,
    ) {
    }
}

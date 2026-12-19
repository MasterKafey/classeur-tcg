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
        /** Entries whose code cannot be stored (see SyncSetListHandler::STORABLE_CODE), logged and left out. */
        public int $skipped = 0,
    ) {
    }
}

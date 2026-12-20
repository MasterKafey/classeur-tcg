<?php

declare(strict_types=1);

namespace App\Collection\Application\Command;

/**
 * Adds the copies a quick-entry text describes, in one batch. The identifiers are opaque UUID strings; the
 * client request identifier is chosen by the interface and makes a replayed request return the same batch.
 */
final readonly class RecordQuickEntry
{
    public function __construct(
        public string $userId,
        public string $setId,
        public string $language,
        public string $text,
        public string $clientRequestId,
    ) {
    }
}

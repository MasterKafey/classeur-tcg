<?php

declare(strict_types=1);

namespace App\Catalog\Domain\QuickEntry;

/** A piece of quick-entry text that gives no line, as typed. */
final readonly class QuickEntryRejection
{
    public function __construct(
        public string $token,
        public RejectionReason $reason,
    ) {
    }
}

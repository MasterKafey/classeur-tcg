<?php

declare(strict_types=1);

namespace App\Collection\Application\Query;

/**
 * Day by day, what today's holdings of the user would have been worth, over the last days.
 */
final readonly class GetCollectionValueHistory
{
    public function __construct(
        public string $userId,
        public int $days,
        public ?string $setId,
    ) {
    }
}

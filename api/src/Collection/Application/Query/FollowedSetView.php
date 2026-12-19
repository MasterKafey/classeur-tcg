<?php

declare(strict_types=1);

namespace App\Collection\Application\Query;

use App\Catalog\Application\Query\SetSummary;

/**
 * A followed set: its catalogue summary (with its synchronisation status) and when it was followed.
 */
final readonly class FollowedSetView
{
    public function __construct(
        public SetSummary $set,
        /** ATOM */
        public string $followedAt,
    ) {
    }
}

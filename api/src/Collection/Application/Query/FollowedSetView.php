<?php

declare(strict_types=1);

namespace App\Collection\Application\Query;

use App\Catalog\Application\Query\SetCoverView;
use App\Catalog\Application\Query\SetSummary;

/**
 * A followed set: its catalogue summary (with its synchronisation status), when it was followed and its cover.
 */
final readonly class FollowedSetView
{
    public function __construct(
        public SetSummary $set,
        /** ATOM */
        public string $followedAt,
        /** @var list<SetCoverView> up to three printings with an image; empty when the set is not ready */
        public array $cover = [],
    ) {
    }
}

<?php

declare(strict_types=1);

namespace App\Collection\Application\Query;

use App\Identity\Application\Query\PublicProfileView;

/**
 * A visible profile with the sets its owner follows (same sets and covers as the owner's list) and the progress
 * of each one. The Presentation layer picks the fields shown to visitors.
 */
final readonly class PublicProfileSetsView
{
    public function __construct(
        public PublicProfileView $profile,
        /** @var list<FollowedSetView> */
        public array $followedSets,
        /** @var array<string, SetProgressView> by set id */
        public array $progress,
    ) {
    }
}

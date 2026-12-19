<?php

declare(strict_types=1);

namespace App\Collection\Application\Command;

/**
 * Both identifiers are opaque UUID strings.
 */
final readonly class FollowSet
{
    public function __construct(
        public string $userId,
        public string $setId,
    ) {
    }
}

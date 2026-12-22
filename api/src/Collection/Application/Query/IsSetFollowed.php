<?php

declare(strict_types=1);

namespace App\Collection\Application\Query;

/** Whether the user follows the set (answered with a bool). */
final readonly class IsSetFollowed
{
    public function __construct(
        public string $userId,
        public string $setId,
    ) {
    }
}

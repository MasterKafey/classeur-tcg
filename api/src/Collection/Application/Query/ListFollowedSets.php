<?php

declare(strict_types=1);

namespace App\Collection\Application\Query;

final readonly class ListFollowedSets
{
    public function __construct(public string $userId)
    {
    }
}

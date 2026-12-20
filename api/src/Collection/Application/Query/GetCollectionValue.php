<?php

declare(strict_types=1);

namespace App\Collection\Application\Query;

/**
 * What the user's collection is worth today, overall and set by set.
 */
final readonly class GetCollectionValue
{
    public function __construct(public string $userId)
    {
    }
}

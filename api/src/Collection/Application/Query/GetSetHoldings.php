<?php

declare(strict_types=1);

namespace App\Collection\Application\Query;

/**
 * The holdings above 0 of the user in one set, followed or not.
 */
final readonly class GetSetHoldings
{
    public function __construct(
        public string $userId,
        public string $setId,
    ) {
    }
}

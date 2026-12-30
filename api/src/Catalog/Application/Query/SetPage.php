<?php

declare(strict_types=1);

namespace App\Catalog\Application\Query;

final readonly class SetPage
{
    /**
     * @param list<SetSummary> $sets
     */
    public function __construct(
        public array $sets,
        public bool $hasMore,
    ) {
    }
}

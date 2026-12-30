<?php

declare(strict_types=1);

namespace App\Catalog\Application\Query;

final readonly class SearchSets
{
    public function __construct(
        public string $game,
        public string $q,
        public int $offset = 0,
    ) {
    }
}

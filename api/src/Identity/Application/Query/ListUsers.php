<?php

declare(strict_types=1);

namespace App\Identity\Application\Query;

final readonly class ListUsers
{
    /**
     * @param positive-int $page 1-based
     */
    public function __construct(
        public string $q = '',
        public int $page = 1,
    ) {
    }
}

<?php

declare(strict_types=1);

namespace App\Catalog\Application\Query;

final readonly class ListAdminSets
{
    public function __construct(
        public string $game,
        /** Blank: the followed or enabled sets. Otherwise a code or a fragment of a name (the caller checks the length). */
        public ?string $q,
    ) {
    }
}

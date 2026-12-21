<?php

declare(strict_types=1);

namespace App\Catalog\Application\Query;

/**
 * The proposals of every user, most recent first, for the administration.
 */
final readonly class ListNameCorrections
{
    /**
     * @param string|null  $status 'pending', 'accepted', 'rejected' or null for all of them; any other value is refused
     * @param positive-int $page   1-based
     */
    public function __construct(
        public ?string $status,
        public int $page = 1,
    ) {
    }
}

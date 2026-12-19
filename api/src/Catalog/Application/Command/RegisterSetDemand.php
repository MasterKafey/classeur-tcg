<?php

declare(strict_types=1);

namespace App\Catalog\Application\Command;

/**
 * The user is an opaque UUID string: Catalog does not know Identity.
 */
final readonly class RegisterSetDemand
{
    public function __construct(
        public string $userId,
        public string $setId,
    ) {
    }
}

<?php

declare(strict_types=1);

namespace App\Catalog\Application\Command;

final readonly class EnableSet
{
    public function __construct(
        public string $setId,
        public bool $enabled,
    ) {
    }
}

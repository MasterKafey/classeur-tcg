<?php

declare(strict_types=1);

namespace App\Catalog\Domain\Port;

final readonly class SourceSet
{
    public function __construct(
        public string $code,
        public string $name,
        public ?\DateTimeImmutable $releaseDate,
        public int $declaredCardCount,
        public string $sourceRef,
    ) {
    }
}

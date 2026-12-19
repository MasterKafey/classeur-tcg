<?php

declare(strict_types=1);

namespace App\Catalog\Domain\Port;

final readonly class SourceCard
{
    /**
     * @param array<string, string> $names      language code => name ("en" always present)
     * @param array<string, mixed>  $attributes game-specific attributes
     * @param list<SourcePrinting>  $printings
     */
    public function __construct(
        public string $sourceCardId,
        public string $number,
        public array $names,
        public array $attributes,
        public array $printings,
    ) {
    }
}

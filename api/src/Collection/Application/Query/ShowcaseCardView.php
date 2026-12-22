<?php

declare(strict_types=1);

namespace App\Collection\Application\Query;

final readonly class ShowcaseCardView
{
    /**
     * @param array<string, string> $names      language => name
     * @param string                $imageKey   key of the stored image of the printing (or of its card)
     * @param ?int                  $priceCents reference price in euro cents, null when unpriced
     */
    public function __construct(
        public string $printingId,
        public string $setId,
        public string $setCode,
        public string $setName,
        public string $number,
        public array $names,
        public string $rarity,
        public string $imageKey,
        public ?int $priceCents,
    ) {
    }
}

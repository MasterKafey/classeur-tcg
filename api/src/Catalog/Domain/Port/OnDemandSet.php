<?php

declare(strict_types=1);

namespace App\Catalog\Domain\Port;

/**
 * A set an on-demand source offers to add: the card list it was found by ($reference, stable and unique for the
 * source), the page of the set, its name, the code printed on its cards, their region and how many numbers it lists.
 */
final readonly class OnDemandSet
{
    public function __construct(
        public string $reference,
        public string $page,
        public string $name,
        public string $code,
        public ?string $region,
        public int $cardCount,
        public ?\DateTimeImmutable $releaseDate,
    ) {
    }
}

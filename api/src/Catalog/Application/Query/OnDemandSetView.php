<?php

declare(strict_types=1);

namespace App\Catalog\Application\Query;

/**
 * A set offered by an on-demand source, with whether it can be added: when it cannot, $refusal tells why (exists,
 * too_many_cards, no_cards, unfit_code) and, for a set already in the catalogue, which one it is.
 */
final readonly class OnDemandSetView
{
    public function __construct(
        public string $reference,
        public string $page,
        public string $name,
        public string $code,
        public ?string $region,
        public int $cardCount,
        /** Y-m-d */
        public ?string $releaseDate,
        public bool $addable,
        public ?string $refusal,
        public ?string $existingSetId,
        public ?string $existingSetCode,
    ) {
    }
}

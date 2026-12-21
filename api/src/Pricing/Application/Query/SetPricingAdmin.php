<?php

declare(strict_types=1);

namespace App\Pricing\Application\Query;

/**
 * What an administrator sees of the pricing of a set: its Cardmarket link, the expansions it could be, and the
 * mapping of each printing.
 */
final readonly class SetPricingAdmin
{
    /**
     * @param string|null               $origin     heuristic | manual; null together with the expansion when there is no link
     * @param list<ExpansionCandidate>  $candidates
     * @param list<PrintingMappingView> $printings  by card number, then rarity order
     */
    public function __construct(
        public ?int $expansionId,
        public ?string $origin,
        public array $candidates,
        public array $printings,
    ) {
    }
}

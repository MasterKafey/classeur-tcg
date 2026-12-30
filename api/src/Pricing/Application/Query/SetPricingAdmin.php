<?php

declare(strict_types=1);

namespace App\Pricing\Application\Query;

/**
 * What an administrator sees of the pricing of a set: its Cardmarket link, the expansions it could be, and the
 * mapping of each printing. The link and candidates are those of the main group (the versions outside the separate
 * editions); each separate edition with versions in the set has its own entry.
 */
final readonly class SetPricingAdmin
{
    /**
     * @param string|null               $origin     heuristic | manual; null together with the expansion when there is no link
     * @param list<ExpansionCandidate>  $candidates
     * @param list<PrintingMappingView> $printings  by card number, then rarity order
     * @param list<EditionLinkView>     $editions   in the order the game's pricing module declares them; empty for a
     *                                              game without separate edition
     */
    public function __construct(
        public ?int $expansionId,
        public ?string $origin,
        public array $candidates,
        public array $printings,
        public array $editions,
    ) {
    }
}

<?php

declare(strict_types=1);

namespace App\Pricing\Domain\Matching;

use App\Pricing\Domain\Port\MarketProductRepository;
use App\Pricing\Domain\PriceMapping;
use App\Pricing\Domain\SetMarketLink;

/**
 * How the printings of one catalogue set (or of one of its separate editions) are mapped to Cardmarket products,
 * for one game.
 */
interface MappingStrategy
{
    /**
     * @param list<PrintingToMatch> $printings       the printings of the set
     * @param SetMarketLink|null    $link            the set's current Cardmarket expansion link
     * @param list<PriceMapping>    $manual          the manual mappings of the set
     * @param list<int>             $takenExpansions expansions already given to another edition of the set: never
     *                                               chosen by the heuristic; a manual link is used as is
     */
    public function match(array $printings, ?SetMarketLink $link, array $manual, MarketProductRepository $products, string $game, array $takenExpansions = []): MatchResult;
}

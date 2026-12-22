<?php

declare(strict_types=1);

namespace App\Pricing\Domain\Matching;

use App\Pricing\Domain\MappingOrigin;
use App\Pricing\Domain\Port\MarketProductRepository;
use App\Pricing\Domain\PriceVariant;
use App\Pricing\Domain\ProductId;
use App\Pricing\Domain\SetMarketLink;

/**
 * Maps each printing to the Cardmarket product the catalogue source gave it (Scryfall's cardmarket_id), when that
 * product exists in the game's product list. One product holds every finish of a card: the normal printing uses
 * the normal fields, foil and etched ones the "-foil" fields.
 *
 * No Cardmarket expansion is involved: the result has neither expansion nor reason. Printings with a manual
 * mapping are left out; a card with a printing left without product is unmatched.
 */
final class ExactMatcher implements MappingStrategy
{
    public function match(array $printings, ?SetMarketLink $link, array $manual, MarketProductRepository $products, string $game): MatchResult
    {
        $manualPrintings = [];
        foreach ($manual as $mapping) {
            $manualPrintings[$mapping->printingId()] = true;
        }
        $todo = array_values(array_filter(
            $printings,
            static fn (PrintingToMatch $printing): bool => !isset($manualPrintings[$printing->printingId]),
        ));

        $ids = [];
        foreach ($todo as $printing) {
            if (null !== $printing->cardmarketId) {
                $ids[$printing->cardmarketId] = true;
            }
        }
        $known = [] === $ids ? [] : $products->namesOf($game, array_keys($ids));

        $mappings = [];
        $unmatched = [];
        foreach ($todo as $printing) {
            if (null === $printing->cardmarketId || !isset($known[$printing->cardmarketId])) {
                $unmatched[$printing->cardId] = true;
                continue;
            }
            $variant = 'normal' === $printing->finish ? PriceVariant::Normal : PriceVariant::Foil;
            $mappings[] = new ProposedMapping($printing->printingId, ProductId::fromInt($printing->cardmarketId), $variant, MappingOrigin::Exact);
        }

        return new MatchResult(null, $mappings, array_map(strval(...), array_keys($unmatched)));
    }
}

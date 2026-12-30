<?php

declare(strict_types=1);

namespace App\Pricing\Domain\Matching;

use App\Pricing\Domain\MappingOrigin;
use App\Pricing\Domain\Port\MarketProductRepository;
use App\Pricing\Domain\PriceVariant;
use App\Pricing\Domain\ProductId;
use App\Pricing\Domain\SetMarketLink;

/**
 * Maps each printing to the Cardmarket product the catalogue source gave it (the printing's own id, else its
 * card's), when that product exists in the game's product list.
 *
 * Which fields of the product price a printing, whatever the game: the normal fields when its finish is
 * "normal", or when its product differs from the one of the card's normal printing (a product of its own);
 * otherwise, the product is shared with the normal printing and the printing reads the shiny ("-foil") fields.
 * A card without a normal printing (or whose normal printing has no product) reads the shiny fields for all its
 * printings: a Magic card sold only in foil. Magic foil and etched printings share the normal product and read
 * the "-foil" fields.
 *
 * No Cardmarket expansion is involved (the taken expansions are ignored): the result has neither expansion nor reason. Printings with a manual
 * mapping are left out (their normal product still counts); a card with a printing left without product is unmatched.
 */
final class ExactMatcher implements MappingStrategy
{
    private const string NORMAL = 'normal';

    public function match(array $printings, ?SetMarketLink $link, array $manual, MarketProductRepository $products, string $game, array $takenExpansions = []): MatchResult
    {
        $manualPrintings = [];
        foreach ($manual as $mapping) {
            $manualPrintings[$mapping->printingId()] = true;
        }
        $todo = array_values(array_filter(
            $printings,
            static fn (PrintingToMatch $printing): bool => !isset($manualPrintings[$printing->printingId]),
        ));

        /** @var array<string, array<int, true>> $normalProducts card => products of its normal printings */
        $normalProducts = [];
        foreach ($printings as $printing) {
            if (self::NORMAL === $printing->finish && null !== $printing->cardmarketId) {
                $normalProducts[$printing->cardId][$printing->cardmarketId] = true;
            }
        }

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
            $ownProduct = isset($normalProducts[$printing->cardId]) && !isset($normalProducts[$printing->cardId][$printing->cardmarketId]);
            $variant = self::NORMAL === $printing->finish || $ownProduct ? PriceVariant::Normal : PriceVariant::Foil;
            $mappings[] = new ProposedMapping($printing->printingId, ProductId::fromInt($printing->cardmarketId), $variant, MappingOrigin::Exact);
        }

        return new MatchResult(null, $mappings, array_map(strval(...), array_keys($unmatched)));
    }
}

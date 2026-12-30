<?php

declare(strict_types=1);

namespace App\Pricing\Domain\Matching;

use App\Pricing\Domain\Port\MarketProductRepository;
use App\Pricing\Domain\PriceVariant;
use App\Pricing\Domain\ProductId;
use App\Pricing\Domain\SetMarketLink;

/**
 * Maps a set by English name, then by product identifier order (the old site's rule, site/cotes.py):
 * Cardmarket lists each rarity of a card as a separate product, created in rarity order.
 *
 * Names are compared once normalised (ProductName: case, hyphens, punctuation and spaces ignored), the products of
 * the exact name being preferred when the expansion has some.
 *
 * 1. The Cardmarket expansion is the manual link, else the one holding the most distinct English names of the
 *    set (on a tie, the one whose product count is closest to the number of versions, then the smallest identifier), kept only if it holds at least max(1, half of them).
 * 2. For each card, its products in that expansion (ascending identifiers) are paired with its versions
 *    (by rarity sort order, then rarity code) only when both counts are equal. Otherwise the card gets
 *    nothing: no price is better than a wrong one. Two cards of the set sharing a name, even only once
 *    normalised, get nothing either: normalising never merges two cards of the set.
 *
 * Printings with a manual mapping are left out, and their products are given to no other printing.
 * Every proposed mapping uses the normal fields: Yu-Gi-Oh rarities are separate products.
 */
final class NameAndOrderMatcher implements MappingStrategy
{
    public function match(array $printings, ?SetMarketLink $link, array $manual, MarketProductRepository $products, string $game): MatchResult
    {
        $names = array_values(array_unique(array_map(static fn (PrintingToMatch $printing): string => $printing->englishName, $printings)));

        $expansionId = $this->expansion($names, \count($printings), $link, $products, $game);
        if (null === $expansionId) {
            return MatchResult::noExpansion();
        }

        $manualPrintings = [];
        $manualProducts = [];
        foreach ($manual as $mapping) {
            $manualPrintings[$mapping->printingId()] = true;
            $manualProducts[$mapping->productId()->toInt()] = true;
        }

        /** @var array<string, list<PrintingToMatch>> $cards card identifier => versions left to map, in first-seen order */
        $cards = [];
        /** @var array<string, array<string, true>> $cardsByName normalised English name => card identifiers */
        $cardsByName = [];
        foreach ($printings as $printing) {
            $cardsByName[self::nameGroup($printing->englishName)][$printing->cardId] = true;
            $cards[$printing->cardId] ??= [];
            if (!isset($manualPrintings[$printing->printingId])) {
                $cards[$printing->cardId][] = $printing;
            }
        }

        $wanted = [];
        foreach ($cards as $versions) {
            if ([] !== $versions) {
                $wanted[$versions[0]->englishName] = true;
            }
        }
        $productsByName = [] === $wanted ? [] : $products->productsOf($game, $expansionId, array_keys($wanted));

        $mappings = [];
        $unmatched = [];
        foreach ($cards as $cardId => $versions) {
            if ([] === $versions) {
                continue;
            }
            $name = $versions[0]->englishName;
            $ids = array_values(array_filter(
                $productsByName[$name] ?? [],
                static fn (int $id): bool => !isset($manualProducts[$id]),
            ));
            sort($ids);
            if (1 !== \count($cardsByName[self::nameGroup($name)]) || \count($ids) !== \count($versions)) {
                $unmatched[] = (string) $cardId;
                continue;
            }
            usort($versions, static fn (PrintingToMatch $a, PrintingToMatch $b): int => [$a->raritySortOrder, $a->rarityCode, $a->printingId] <=> [$b->raritySortOrder, $b->rarityCode, $b->printingId]);
            foreach ($versions as $i => $version) {
                $mappings[] = new ProposedMapping($version->printingId, ProductId::fromInt($ids[$i]), PriceVariant::Normal);
            }
        }

        return new MatchResult($expansionId, $mappings, $unmatched);
    }

    /** The normalised name; a name without letters nor digits stays apart, under its exact spelling. */
    private static function nameGroup(string $name): string
    {
        $key = ProductName::key($name);

        return '' === $key ? "\0".$name : $key;
    }

    /**
     * @param list<string> $names
     */
    private function expansion(array $names, int $printingCount, ?SetMarketLink $link, MarketProductRepository $products, string $game): ?int
    {
        if (null !== $link && $link->isManual()) {
            return $link->expansionId();
        }
        if ([] === $names) {
            return null;
        }
        $best = $products->bestExpansionFor($game, $names, $printingCount);
        if (null === $best || $best['matchedNames'] < max(1, intdiv(\count($names), 2))) {
            return null;
        }

        return $best['expansionId'];
    }
}

<?php

declare(strict_types=1);

namespace App\Pricing\Domain\Matching;

use App\Pricing\Domain\Port\MarketProductRepository;
use App\Pricing\Domain\PriceVariant;
use App\Pricing\Domain\ProductId;
use App\Pricing\Domain\SetMarketLink;

/**
 * Maps a set (or one of its separate editions) by name group: all the versions sharing a normalised English name
 * (ProductName::key), whatever their card, are paired with the products of that name in the Cardmarket expansion.
 *
 * 1. The expansion is the manual link, else HeuristicExpansion::choose on the English names of the versions (the
 *    taken expansions excluded), kept only if it holds at least half of the names.
 * 2. Versions with a manual mapping, and their products, are left out before counting.
 * 3. In each group, the versions are sorted by rarity sort order, then by card number in natural order (letter
 *    prefix, numeric part as an integer, suffix: 005A < 005B < 144 < B002), then by printing identifier; the
 *    products by ascending identifier (Cardmarket creates them in rarity order). They are paired one to one only
 *    when both counts are equal; otherwise every card of the group is left unmatched: no price is better than a
 *    wrong one.
 *
 * Grouping across cards is the point: an alternate art is a card of its own (its own number) under the same name,
 * sold as another product of that name. The number breaks ties between versions of the same rarity (twin
 * alternate arts), because the printing identifier is random and says nothing of the Cardmarket order.
 *
 * A version whose rarity is one of $foilRarities is priced from the "-foil" fields, any other from the normal ones.
 */
final readonly class NameGroupMatcher implements MappingStrategy
{
    /**
     * @param list<string> $foilRarities rarity codes whose prices are only in the "-foil" fields
     */
    public function __construct(private array $foilRarities = [])
    {
    }

    public function match(array $printings, ?SetMarketLink $link, array $manual, MarketProductRepository $products, string $game, array $takenExpansions = []): MatchResult
    {
        $names = array_values(array_unique(array_map(static fn (PrintingToMatch $printing): string => $printing->englishName, $printings)));

        $expansionId = null !== $link && $link->isManual()
            ? $link->expansionId()
            : HeuristicExpansion::choose($products, $game, $names, \count($printings), $takenExpansions);
        if (null === $expansionId) {
            return MatchResult::noExpansion();
        }

        $manualPrintings = [];
        $manualProducts = [];
        foreach ($manual as $mapping) {
            $manualPrintings[$mapping->printingId()] = true;
            $manualProducts[$mapping->productId()->toInt()] = true;
        }

        /** @var array<string, list<PrintingToMatch>> $groups normalised name => versions left to map */
        $groups = [];
        foreach ($printings as $printing) {
            if (!isset($manualPrintings[$printing->printingId])) {
                $groups[self::nameGroup($printing->englishName)][] = $printing;
            }
        }
        if ([] === $groups) {
            return new MatchResult($expansionId, [], []);
        }

        $wanted = [];
        foreach ($groups as $versions) {
            foreach ($versions as $version) {
                $wanted[$version->englishName] = true;
            }
        }
        $productsByName = $products->productsOf($game, $expansionId, array_map(strval(...), array_keys($wanted)));

        $foil = array_flip($this->foilRarities);
        $mappings = [];
        $unmatched = [];
        foreach ($groups as $versions) {
            $ids = [];
            foreach ($versions as $version) {
                foreach ($productsByName[$version->englishName] ?? [] as $id) {
                    if (!isset($manualProducts[$id])) {
                        $ids[$id] = $id;
                    }
                }
            }
            $ids = array_values($ids);
            sort($ids);

            if (\count($ids) !== \count($versions)) {
                foreach ($versions as $version) {
                    $unmatched[$version->cardId] = true;
                }
                continue;
            }

            usort($versions, static fn (PrintingToMatch $a, PrintingToMatch $b): int => [$a->raritySortOrder, ...self::numberKey($a->number), $a->printingId]
                <=> [$b->raritySortOrder, ...self::numberKey($b->number), $b->printingId]);
            foreach ($versions as $i => $version) {
                $variant = isset($foil[$version->rarityCode]) ? PriceVariant::Foil : PriceVariant::Normal;
                $mappings[] = new ProposedMapping($version->printingId, ProductId::fromInt($ids[$i]), $variant);
            }
        }

        return new MatchResult($expansionId, $mappings, array_map(strval(...), array_keys($unmatched)));
    }

    /**
     * The natural sort key of a card number: letter prefix, numeric part as an integer, then the rest.
     *
     * @return array{string, int, string}
     */
    private static function numberKey(string $number): array
    {
        preg_match('/^(\D*)(\d*)(.*)$/s', strtoupper($number), $parts);

        return [$parts[1] ?? '', (int) ($parts[2] ?? 0), $parts[3] ?? ''];
    }

    /** The normalised name; a name without letters nor digits stays apart, under its exact spelling. */
    private static function nameGroup(string $name): string
    {
        $key = ProductName::key($name);

        return '' === $key ? "\0".$name : $key;
    }
}

<?php

declare(strict_types=1);

namespace App\Pricing\Domain\Matching;

use App\Pricing\Domain\Port\MarketProductRepository;

/**
 * The Cardmarket expansion a set (or one of its separate editions) is computed to be, when no manual link decides.
 *
 * With no expansion taken, it is MarketProductRepository::bestExpansionFor. Otherwise it is the first of the best
 * expansionCandidates that is not taken (enough candidates are asked for: one more than the taken ones). Either way
 * it is kept only if it holds at least max(1, half of the names).
 */
final class HeuristicExpansion
{
    /**
     * @param list<string> $names         the distinct English names of the versions to map
     * @param int          $printingCount the number of versions to map
     * @param list<int>    $taken         expansions already given to another edition of the set
     */
    public static function choose(MarketProductRepository $products, string $game, array $names, int $printingCount, array $taken): ?int
    {
        if ([] === $names) {
            return null;
        }
        $threshold = max(1, intdiv(\count($names), 2));

        if ([] === $taken) {
            $best = $products->bestExpansionFor($game, $names, $printingCount);

            return null === $best || $best['matchedNames'] < $threshold ? null : $best['expansionId'];
        }

        $taken = array_flip($taken);
        foreach ($products->expansionCandidates($game, $names, \count($taken) + 1, $printingCount) as $candidate) {
            if (!isset($taken[$candidate['expansionId']])) {
                return $candidate['matchedNames'] < $threshold ? null : $candidate['expansionId'];
            }
        }

        return null;
    }

    /**
     * Whether the names are held by at least two distinct expansions, each passing the threshold of choose(): the
     * expansion of a separate edition and the one of the other versions are both listed at Cardmarket. With a single
     * one, nothing tells which of the two it is.
     *
     * @param list<string> $names         the distinct English names of the versions to map
     * @param int          $printingCount the number of versions to map
     */
    public static function pairIsPresent(MarketProductRepository $products, string $game, array $names, int $printingCount): bool
    {
        if ([] === $names) {
            return false;
        }
        $threshold = max(1, intdiv(\count($names), 2));
        $passing = array_filter(
            $products->expansionCandidates($game, $names, 2, $printingCount),
            static fn (array $candidate): bool => $candidate['matchedNames'] >= $threshold,
        );

        return \count($passing) >= 2;
    }
}

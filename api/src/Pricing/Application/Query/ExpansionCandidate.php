<?php

declare(strict_types=1);

namespace App\Pricing\Application\Query;

/**
 * A Cardmarket expansion that could be the one of a set.
 */
final readonly class ExpansionCandidate
{
    /**
     * @param list<string> $sampleNames names of its 3 first products, by identifier
     */
    public function __construct(
        public int $expansionId,
        public int $matchedNames,
        public int $productCount,
        public array $sampleNames,
    ) {
    }
}

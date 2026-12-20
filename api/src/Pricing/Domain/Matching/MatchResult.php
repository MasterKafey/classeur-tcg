<?php

declare(strict_types=1);

namespace App\Pricing\Domain\Matching;

final readonly class MatchResult
{
    /** No Cardmarket expansion could be chosen for the set: nothing is mapped. */
    public const NO_EXPANSION = 'no_expansion';

    /**
     * @param int|null              $expansionId      the Cardmarket expansion used, null when none was chosen
     * @param list<ProposedMapping> $mappings
     * @param list<string>          $unmatchedCardIds cards with versions left to map but no exact product count
     * @param string|null           $reason           why nothing was mapped (self::NO_EXPANSION), null otherwise
     */
    public function __construct(
        public ?int $expansionId,
        public array $mappings,
        public array $unmatchedCardIds,
        public ?string $reason = null,
    ) {
    }

    public static function noExpansion(): self
    {
        return new self(null, [], [], self::NO_EXPANSION);
    }
}

<?php

declare(strict_types=1);

namespace App\Pricing\Infrastructure\Game;

use App\Pricing\Application\Port\PricingModule;
use App\Pricing\Domain\Matching\ExactMatcher;
use App\Pricing\Domain\Matching\MappingStrategy;

/**
 * Magic: The Gathering at Cardmarket (game 1): one product per card, found by the id Scryfall gives each card.
 */
final readonly class MagicPricing implements PricingModule
{
    public function code(): string
    {
        return 'magic';
    }

    public function cardmarketGameId(): int
    {
        return 1;
    }

    public function separateEditions(): array
    {
        return [];
    }

    public function mappingStrategy(): MappingStrategy
    {
        return new ExactMatcher();
    }
}

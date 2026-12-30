<?php

declare(strict_types=1);

namespace App\Pricing\Infrastructure\Game;

use App\Pricing\Application\Port\PricingModule;
use App\Pricing\Domain\Matching\ExactMatcher;
use App\Pricing\Domain\Matching\MappingStrategy;

/**
 * Pokémon at Cardmarket (game 6): one product per version, found by the product id the catalogue source gives each version.
 */
final readonly class PokemonPricing implements PricingModule
{
    public function code(): string
    {
        return 'pokemon';
    }

    public function cardmarketGameId(): int
    {
        return 6;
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

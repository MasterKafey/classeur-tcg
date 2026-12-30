<?php

declare(strict_types=1);

namespace App\Pricing\Infrastructure\Game;

use App\Pricing\Application\Port\PricingModule;
use App\Pricing\Domain\Matching\MappingStrategy;
use App\Pricing\Domain\Matching\NameGroupMatcher;

/**
 * Cyberpunk TCG at Cardmarket (game 23): the Beta versions of a set are an expansion of their own, and each version
 * (alternate arts included) is a product of its card's name, mapped by name group. Rare and above are only sold as
 * foils: their prices are in the "-foil" fields.
 */
final readonly class CyberpunkPricing implements PricingModule
{
    public function code(): string
    {
        return 'cyberpunk';
    }

    public function cardmarketGameId(): int
    {
        return 23;
    }

    public function separateEditions(): array
    {
        return ['beta'];
    }

    public function mappingStrategy(): MappingStrategy
    {
        return new NameGroupMatcher(foilRarities: ['R', 'E', 'S', 'IO', 'IL', 'IS', 'NR']);
    }
}

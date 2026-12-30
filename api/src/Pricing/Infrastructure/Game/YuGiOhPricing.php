<?php

declare(strict_types=1);

namespace App\Pricing\Infrastructure\Game;

use App\Pricing\Application\Port\PricingModule;
use App\Pricing\Domain\Matching\MappingStrategy;
use App\Pricing\Domain\Matching\NameAndOrderMatcher;

/**
 * Yu-Gi-Oh! at Cardmarket (game 3): one product per rarity, mapped by English name then identifier order.
 */
final readonly class YuGiOhPricing implements PricingModule
{
    public function code(): string
    {
        return 'yugioh';
    }

    public function cardmarketGameId(): int
    {
        return 3;
    }

    public function separateEditions(): array
    {
        return [];
    }

    public function mappingStrategy(): MappingStrategy
    {
        return new NameAndOrderMatcher();
    }
}

<?php

declare(strict_types=1);

namespace App\Pricing\Domain\Port;

/**
 * Per-game pricing state (pricing_game_state).
 */
interface PricingStateRepository
{
    /**
     * The creation date of the product list last loaded for the game, null before the first load.
     */
    public function productsLoadedAt(string $game): ?\DateTimeImmutable;

    public function markProductsLoaded(string $game, \DateTimeImmutable $at): void;
}

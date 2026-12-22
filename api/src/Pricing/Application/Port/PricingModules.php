<?php

declare(strict_types=1);

namespace App\Pricing\Application\Port;

/**
 * The games that have prices.
 */
interface PricingModules
{
    /** Null when the game has no pricing module. */
    public function find(string $game): ?PricingModule;

    /** @return list<PricingModule> */
    public function all(): array;
}

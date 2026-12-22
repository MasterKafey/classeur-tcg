<?php

declare(strict_types=1);

namespace App\Pricing\Application\Port;

use App\Pricing\Domain\Matching\MappingStrategy;

/**
 * The pricing of one game: where its prices are found at Cardmarket and how its printings are mapped to
 * Cardmarket products. A game without module is not priced.
 */
interface PricingModule
{
    /** Game code of the catalogue ("yugioh"). */
    public function code(): string;

    /** Identifier of the game at Cardmarket (Yu-Gi-Oh = 3). */
    public function cardmarketGameId(): int;

    public function mappingStrategy(): MappingStrategy;
}

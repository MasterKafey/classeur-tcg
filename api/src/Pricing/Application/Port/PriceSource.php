<?php

declare(strict_types=1);

namespace App\Pricing\Application\Port;

use App\Pricing\Application\Exception\PriceSourceUnavailable;

/**
 * The files of a price source (Cardmarket): the single-card product list and the price guide of a game.
 * Their iterables stream: they are meant to be read once, straight into the repositories.
 */
interface PriceSource
{
    /**
     * @param string $game             game code of the catalogue ("yugioh")
     * @param int    $cardmarketGameId identifier of the game at Cardmarket (Yu-Gi-Oh = 3)
     *
     * @throws PriceSourceUnavailable
     */
    public function productList(string $game, int $cardmarketGameId): ProductList;

    /**
     * @throws PriceSourceUnavailable
     */
    public function priceGuide(string $game, int $cardmarketGameId): PriceGuide;
}

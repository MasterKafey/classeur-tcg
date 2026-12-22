<?php

declare(strict_types=1);

namespace App\Pricing\Infrastructure\Cardmarket;

use App\Pricing\Application\Exception\PriceSourceUnavailable;
use App\Pricing\Application\Port\PriceGuide;
use App\Pricing\Application\Port\PriceSource;
use App\Pricing\Application\Port\ProductList;

/**
 * Synthetic Cardmarket files (PRICE_SOURCE=fixture): "products_<id>.json" and "price_guide_<id>.json" read from a
 * directory, aligned on the English names of the catalogue fixtures. Never touches the network.
 */
final readonly class FixtureCardmarketSource implements PriceSource
{
    public function __construct(
        private string $directory,
        private CardmarketFileReader $reader,
    ) {
    }

    public function productList(string $game, int $cardmarketGameId): ProductList
    {
        return $this->reader->productList($this->file('products', $cardmarketGameId), $game);
    }

    public function priceGuide(string $game, int $cardmarketGameId): PriceGuide
    {
        return $this->reader->priceGuide($this->file('price_guide', $cardmarketGameId));
    }

    /**
     * @throws PriceSourceUnavailable
     */
    private function file(string $name, int $cardmarketGameId): string
    {
        $path = \sprintf('%s/%s_%d.json', $this->directory, $name, $cardmarketGameId);
        if (!is_file($path)) {
            throw new PriceSourceUnavailable(\sprintf('No Cardmarket fixture "%s".', basename($path)));
        }

        return $path;
    }
}

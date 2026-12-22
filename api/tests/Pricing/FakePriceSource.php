<?php

declare(strict_types=1);

namespace App\Tests\Pricing;

use App\Pricing\Application\Exception\PriceSourceUnavailable;
use App\Pricing\Application\Port\GuideEntry;
use App\Pricing\Application\Port\PriceGuide;
use App\Pricing\Application\Port\PriceSource;
use App\Pricing\Application\Port\ProductList;
use App\Pricing\Domain\MarketProduct;

/**
 * A price source answering from memory, counting the files asked, and able to fail like Cardmarket.
 */
final class FakePriceSource implements PriceSource
{
    public int $productListCalls = 0;
    public int $priceGuideCalls = 0;
    public bool $productListFails = false;
    public bool $priceGuideFails = false;

    /**
     * @param list<MarketProduct> $products
     * @param list<GuideEntry>    $entries
     */
    public function __construct(
        public \DateTimeImmutable $productsCreatedAt = new \DateTimeImmutable('2026-12-20 02:12:31+01:00'),
        public array $products = [],
        public string $guideDate = '2026-12-20',
        public array $entries = [],
    ) {
    }

    public function productList(string $game, int $cardmarketGameId): ProductList
    {
        ++$this->productListCalls;
        if ($this->productListFails) {
            throw new PriceSourceUnavailable('Cardmarket is down.');
        }

        return new ProductList($this->productsCreatedAt, (fn (): \Generator => yield from $this->products)());
    }

    public function priceGuide(string $game, int $cardmarketGameId): PriceGuide
    {
        ++$this->priceGuideCalls;
        if ($this->priceGuideFails) {
            throw new PriceSourceUnavailable('Cardmarket is down.');
        }

        return new PriceGuide($this->guideDate, (fn (): \Generator => yield from $this->entries)());
    }
}

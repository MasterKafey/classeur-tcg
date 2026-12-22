<?php

declare(strict_types=1);

namespace App\Tests\Unit\Pricing\Infrastructure\Cardmarket;

use App\Pricing\Application\Exception\PriceSourceUnavailable;
use App\Pricing\Application\Port\GuideEntry;
use App\Pricing\Domain\MarketProduct;
use App\Pricing\Domain\Price;
use App\Pricing\Infrastructure\Cardmarket\CardmarketFileReader;
use App\Pricing\Infrastructure\Cardmarket\FixtureCardmarketSource;
use PHPUnit\Framework\TestCase;

final class FixtureCardmarketSourceTest extends TestCase
{
    private const DIRECTORY = __DIR__.'/../../../../../fixtures/cardmarket';

    private FixtureCardmarketSource $source;

    protected function setUp(): void
    {
        $this->source = new FixtureCardmarketSource(self::DIRECTORY, new CardmarketFileReader());
    }

    public function test_product_list_is_read_from_the_fixture_without_network(): void
    {
        $list = $this->source->productList('yugioh', 3);

        self::assertEquals(new \DateTimeImmutable('2026-12-20T01:12:31+00:00'), $list->createdAt);
        /** @var list<MarketProduct> $products */
        $products = [...$list->products];
        self::assertCount(21, $products, 'the entry without idProduct is skipped');
        self::assertSame('yugioh', $products[0]->game);
        self::assertSame(990001, $products[0]->productId->toInt());
        self::assertSame('Mistwarden Sentinel', $products[0]->name);
        self::assertSame(9901, $products[0]->expansionId);
        $names = array_map(static fn (MarketProduct $product): string => $product->name, $products);
        self::assertContains('Dark Magician', $names, 'aligned on the YGOPRODeck fixture');
        self::assertContains("Magician's Rod", $names);
    }

    public function test_price_guide_is_read_from_the_fixture_without_network(): void
    {
        $guide = $this->source->priceGuide('yugioh', 3);

        self::assertSame('2026-12-20', $guide->date);
        /** @var list<GuideEntry> $entries */
        $entries = [...$guide->entries];
        self::assertCount(19, $entries);
        self::assertEquals(new GuideEntry(990101, new Price(250, 150, 240, 260, 245, 255), new Price(310, 200, 300, null, 305, 320)), $entries[14]);
    }

    public function test_a_game_without_fixture_is_unavailable(): void
    {
        $this->expectException(PriceSourceUnavailable::class);

        $this->source->priceGuide('lorcana', 2);
    }
}

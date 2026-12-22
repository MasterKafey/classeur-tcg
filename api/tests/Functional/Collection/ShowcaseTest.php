<?php

declare(strict_types=1);

namespace App\Tests\Functional\Collection;

use App\Pricing\Domain\DailyPrice;
use App\Pricing\Domain\Port\PriceMappingRepository;
use App\Pricing\Domain\Port\PriceRepository;
use App\Pricing\Domain\Price;
use App\Pricing\Domain\PriceMapping;
use App\Pricing\Domain\PriceVariant;
use App\Pricing\Domain\ProductId;

final class ShowcaseTest extends CollectionApiTestCase
{
    public function test_it_requires_a_session(): void
    {
        $this->client->request('GET', '/api/collection/showcase');

        $this->assertProblem(401, 'unauthenticated');
    }

    public function test_an_empty_collection_has_no_card(): void
    {
        $this->loginAsMember();

        $this->client->request('GET', '/api/collection/showcase');

        self::assertResponseStatusCodeSame(200);
        self::assertSame('{"cards":[]}', $this->client->getResponse()->getContent());
    }

    public function test_the_three_best_cards_with_the_exact_shape(): void
    {
        $demo1 = $this->loadDemoSets();
        $this->loginAsMember();
        $first = $this->printingOf($demo1, '001');
        $third = $this->printingOf($demo1, '003');
        $fourth = $this->printingOf($demo1, '004');
        $this->map($demo1, $first, 990001);
        $this->map($demo1, $third, 990003);
        $this->price($first, '-1 day', new Price(null, null, 150, null, null, null));
        $this->price($third, '-1 day', new Price(null, null, 300, null, null, null));
        // 004 (SR) and 002 (C) are unpriced: the rarer one is kept, and 002 falls out of the three.
        $this->quickEntry($demo1, '001*2', 'fr');
        $this->quickEntry($demo1, '001', 'en');
        $this->quickEntry($demo1, '002+003+004', 'fr');

        $this->client->request('GET', '/api/collection/showcase');
        $body = $this->responseJson();

        self::assertResponseStatusCodeSame(200);
        self::assertSame(['cards'], array_keys($body));
        $cards = $body['cards'];
        self::assertIsArray($cards);
        self::assertCount(3, $cards);
        $keys = ['printingId', 'setId', 'setCode', 'setName', 'number', 'names', 'rarity', 'imageUrl', 'priceCents'];
        foreach ($cards as $card) {
            self::assertIsArray($card);
            self::assertSame($keys, array_keys($card));
            self::assertIsString($card['imageUrl']);
            self::assertMatchesRegularExpression('#^/api/catalog/images/yugioh/DEMO1/[A-Za-z0-9-]{1,10}\.jpg$#', $card['imageUrl']);
            self::assertSame($demo1, $card['setId']);
            self::assertSame('DEMO1', $card['setCode']);
            self::assertIsArray($card['names']);
            self::assertArrayHasKey('en', $card['names']);
        }
        self::assertSame([$third, $first, $fourth], array_column($cards, 'printingId'));
        self::assertSame(['003', '001', '004'], array_column($cards, 'number'));
        self::assertSame(['R', 'C', 'SR'], array_column($cards, 'rarity'));
        self::assertSame([300, 150, null], array_column($cards, 'priceCents'));
    }

    public function test_another_user_does_not_see_these_cards(): void
    {
        $demo1 = $this->loadDemoSets();
        $this->loginAsMember();
        $this->quickEntry($demo1, '001*3');
        $this->postJson('/api/auth/logout');
        $this->registerAndConfirm('autre@exemple.fr');
        $this->login('autre@exemple.fr');

        $this->client->request('GET', '/api/collection/showcase');

        self::assertSame('{"cards":[]}', $this->client->getResponse()->getContent());
    }

    private function price(string $printingId, string $when, Price $price): void
    {
        static::getContainer()->get(PriceRepository::class)->upsertMany([new DailyPrice($printingId, new \DateTimeImmutable($when), $price)]);
    }

    private function map(string $setId, string $printingId, int $product): void
    {
        static::getContainer()->get(PriceMappingRepository::class)->saveManual(
            PriceMapping::manual($printingId, $setId, 'yugioh', ProductId::fromInt($product), PriceVariant::Normal, new \DateTimeImmutable('-1 year')),
        );
    }
}

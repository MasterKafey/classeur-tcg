<?php

declare(strict_types=1);

namespace App\Tests\Functional\Collection;

use App\Catalog\Domain\GameCode;
use App\Catalog\Domain\Port\SetRepository;
use App\Pricing\Domain\DailyPrice;
use App\Pricing\Domain\Port\PriceMappingRepository;
use App\Pricing\Domain\Port\PriceRepository;
use App\Pricing\Domain\Price;
use App\Pricing\Domain\PriceMapping;
use App\Pricing\Domain\PriceVariant;
use App\Pricing\Domain\ProductId;

final class ValueControllerTest extends CollectionApiTestCase
{
    public function test_routes_require_a_session(): void
    {
        foreach (['/api/collection/value', '/api/collection/value/history'] as $uri) {
            $this->client->request('GET', $uri);
            $this->assertProblem(401, 'unauthenticated');
        }
    }

    public function test_value_has_the_exact_shape_and_adds_the_languages(): void
    {
        $demo1 = $this->loadDemoSets();
        $this->loginAsMember();
        $first = $this->printingOf($demo1, '001');
        $this->map($demo1, $first);
        $this->quickEntry($demo1, '001*3', 'fr');
        $this->quickEntry($demo1, '001*2', 'en');
        // 002 has no price.
        $this->quickEntry($demo1, '002*4', 'fr');
        $this->price($first, '-3 days', new Price(100, 40, 120, 90, 95, 110));
        $this->price($first, '-1 day', new Price(100, 40, 150, 90, 95, 110));

        $this->client->request('GET', '/api/collection/value');
        $body = $this->responseJson();

        self::assertResponseStatusCodeSame(200);
        self::assertSame(
            ['currency' => 'EUR', 'priceDate' => $this->day('-1 day'), 'totalCents' => 750, 'pricedCopies' => 5, 'unpricedCopies' => 4,
                'sets' => [['setId' => $demo1, 'valueCents' => 750, 'pricedCopies' => 5, 'unpricedCopies' => 4]]],
            $body,
        );
    }

    public function test_value_of_an_empty_or_unpriced_collection(): void
    {
        $demo1 = $this->loadDemoSets();
        $this->loginAsMember();

        $this->client->request('GET', '/api/collection/value');
        self::assertResponseStatusCodeSame(200);
        self::assertSame(
            ['currency' => 'EUR', 'priceDate' => null, 'totalCents' => 0, 'pricedCopies' => 0, 'unpricedCopies' => 0, 'sets' => []],
            $this->responseJson(),
        );

        $this->quickEntry($demo1, '001*2');
        $this->client->request('GET', '/api/collection/value');
        self::assertSame(
            ['currency' => 'EUR', 'priceDate' => null, 'totalCents' => 0, 'pricedCopies' => 0, 'unpricedCopies' => 2,
                'sets' => [['setId' => $demo1, 'valueCents' => 0, 'pricedCopies' => 0, 'unpricedCopies' => 2]]],
            $this->responseJson(),
        );
    }

    public function test_another_user_does_not_see_the_holdings(): void
    {
        $demo1 = $this->loadDemoSets();
        $this->loginAsMember();
        $first = $this->printingOf($demo1, '001');
        $this->map($demo1, $first);
        $this->price($first, '-1 day', new Price(null, null, 150, null, null, null));
        $this->quickEntry($demo1, '001*3');
        $this->postJson('/api/auth/logout');
        $this->registerAndConfirm('autre@exemple.fr');
        $this->login('autre@exemple.fr');

        $this->client->request('GET', '/api/collection/value');
        self::assertSame(0, $this->responseJson()['totalCents']);
        $this->client->request('GET', '/api/collection/value/history');
        self::assertSame([], $this->responseList());
    }

    public function test_history_is_ascending_with_the_current_quantities(): void
    {
        $demo1 = $this->loadDemoSets();
        $this->loginAsMember();
        $first = $this->printingOf($demo1, '001');
        $this->map($demo1, $first);
        $this->quickEntry($demo1, '001*3', 'fr');
        $this->quickEntry($demo1, '001*2', 'en');
        $this->price($first, '-200 days', new Price(null, null, 999, null, null, null));
        $this->price($first, '-3 days', new Price(null, null, 100, null, null, null));
        $this->price($first, '-1 day', new Price(null, null, 150, null, null, null));

        $this->client->request('GET', '/api/collection/value/history');
        self::assertResponseStatusCodeSame(200);
        self::assertSame(
            [['date' => $this->day('-3 days'), 'valueCents' => 500], ['date' => $this->day('-1 day'), 'valueCents' => 750]],
            $this->responseList(),
        );

        $this->client->request('GET', '/api/collection/value/history?days=365');
        self::assertSame(
            [['date' => $this->day('-200 days'), 'valueCents' => 4995], ['date' => $this->day('-3 days'), 'valueCents' => 500], ['date' => $this->day('-1 day'), 'valueCents' => 750]],
            $this->responseList(),
        );
    }

    public function test_history_set_restricts_the_holdings(): void
    {
        $demo1 = $this->loadDemoSets();
        $demo2 = static::getContainer()->get(SetRepository::class)->findByCode(GameCode::fromString('yugioh'), 'DEMO2')?->id()->toString();
        self::assertIsString($demo2);
        $this->loginAsMember();
        $first = $this->printingOf($demo1, '001');
        $this->map($demo1, $first);
        $this->quickEntry($demo1, '001*2');
        $this->price($first, '-1 day', new Price(null, null, 150, null, null, null));

        $this->client->request('GET', '/api/collection/value/history?setId='.$demo1);
        self::assertSame([['date' => $this->day('-1 day'), 'valueCents' => 300]], $this->responseList());

        $this->client->request('GET', '/api/collection/value/history?setId='.$demo2);
        self::assertResponseStatusCodeSame(200);
        self::assertSame([], $this->responseList());
    }

    public function test_a_priced_printing_whose_mapping_is_removed_counts_as_unpriced(): void
    {
        $demo1 = $this->loadDemoSets();
        $this->loginAsMember();
        $first = $this->printingOf($demo1, '001');
        $this->map($demo1, $first);
        $this->quickEntry($demo1, '001*2');
        $this->price($first, '-1 day', new Price(null, null, 150, null, null, null));

        $this->client->request('GET', '/api/collection/value');
        self::assertSame([300, 2, 0], [$this->responseJson()['totalCents'], $this->responseJson()['pricedCopies'], $this->responseJson()['unpricedCopies']]);

        static::getContainer()->get(PriceMappingRepository::class)->removeManual($first);

        $this->client->request('GET', '/api/collection/value');
        $body = $this->responseJson();
        self::assertSame([0, 0, 2, null], [$body['totalCents'], $body['pricedCopies'], $body['unpricedCopies'], $body['priceDate']]);
        $this->client->request('GET', '/api/collection/value/history');
        self::assertSame([], $this->responseList(), 'the history drops the unmapped printing as well');
    }

    public function test_history_without_holding_is_an_empty_list(): void
    {
        $this->loginAsMember();

        $this->client->request('GET', '/api/collection/value/history');

        self::assertResponseStatusCodeSame(200);
        self::assertSame('[]', $this->client->getResponse()->getContent());
    }

    public function test_history_days_outside_7_to_365_are_refused(): void
    {
        $this->loginAsMember();

        foreach (['6', '366', '0', '-1', 'abc', '', '90.5'] as $days) {
            $this->client->request('GET', '/api/collection/value/history?days='.$days);
            $this->assertProblem(422, 'invalid_days');
        }
        foreach (['7', '365'] as $days) {
            $this->client->request('GET', '/api/collection/value/history?days='.$days);
            self::assertResponseStatusCodeSame(200);
        }
    }

    public function test_history_covers_90_days_by_default(): void
    {
        $demo1 = $this->loadDemoSets();
        $this->loginAsMember();
        $first = $this->printingOf($demo1, '001');
        $this->map($demo1, $first);
        $this->quickEntry($demo1, '001*1');
        $this->price($first, '-91 days', new Price(null, null, 100, null, null, null));
        $this->price($first, '-89 days', new Price(null, null, 200, null, null, null));

        $this->client->request('GET', '/api/collection/value/history');

        self::assertSame([['date' => $this->day('-89 days'), 'valueCents' => 200]], $this->responseList());
    }

    public function test_history_of_a_set_id_given_as_a_list_is_not_found(): void
    {
        $this->loginAsMember();

        $this->client->request('GET', '/api/collection/value/history?setId[]=x');

        $this->assertProblem(404, 'not_found');
    }

    public function test_history_of_a_malformed_set_id_is_not_found(): void
    {
        $this->loginAsMember();

        $this->client->request('GET', '/api/collection/value/history?setId=not-a-uuid');

        $this->assertProblem(404, 'not_found');
    }

    private function price(string $printingId, string $when, Price $price): void
    {
        static::getContainer()->get(PriceRepository::class)->upsertMany([new DailyPrice($printingId, new \DateTimeImmutable($when), $price)]);
    }

    private function map(string $setId, string $printingId): void
    {
        static::getContainer()->get(PriceMappingRepository::class)->saveManual(
            PriceMapping::manual($printingId, $setId, 'yugioh', ProductId::fromInt(990001), PriceVariant::Normal, new \DateTimeImmutable('-1 year')),
        );
    }

    private function day(string $when): string
    {
        return (new \DateTimeImmutable($when))->format('Y-m-d');
    }
}

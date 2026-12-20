<?php

declare(strict_types=1);

namespace App\Tests\Functional\Pricing;

use App\Catalog\Application\Query\GetSetPrintings;
use App\Catalog\Application\Query\PrintingView;
use App\Pricing\Domain\DailyPrice;
use App\Pricing\Domain\MarketProduct;
use App\Pricing\Domain\Port\MarketProductRepository;
use App\Pricing\Domain\Port\PriceMappingRepository;
use App\Pricing\Domain\Port\PriceRepository;
use App\Pricing\Domain\Price;
use App\Pricing\Domain\PriceMapping;
use App\Pricing\Domain\PriceVariant;
use App\Pricing\Domain\ProductId;
use App\Shared\Application\QueryBus;
use App\Tests\Functional\Catalog\CatalogApiTestCase;

final class PricesControllerTest extends CatalogApiTestCase
{
    private const UNKNOWN = '0197c4e0-5f3a-7b2c-9d1e-8a4b6c2d1e0f';
    private const PRICE_KEYS = ['date', 'avg', 'low', 'trend', 'avg1', 'avg7', 'avg30', 'reference'];

    public function test_routes_require_a_session(): void
    {
        foreach (['/api/pricing/sets/'.self::UNKNOWN.'/prices', '/api/pricing/printings/'.self::UNKNOWN.'/history'] as $uri) {
            $this->client->request('GET', $uri);
            $this->assertProblem(401, 'unauthenticated');
        }
    }

    public function test_set_prices_have_the_exact_shape(): void
    {
        $setId = $this->loadDemoSets();
        [$first, $second] = $this->printingIds($setId);
        $this->price($first, '-3 days', new Price(100, 40, 130, 90, 95, 120));
        $this->price($first, '-1 day', new Price(110, 45, null, 91, 96, null));
        $this->price($second, '-2 days', new Price(null, null, null, null, null, null));
        $this->loginAsMember();

        $this->client->request('GET', '/api/pricing/sets/'.$setId.'/prices');
        $body = $this->responseJson();

        self::assertResponseStatusCodeSame(200);
        self::assertSame(['priceDate', 'prices'], array_keys($body));
        self::assertSame($this->day('-1 day'), $body['priceDate']);
        self::assertIsArray($body['prices']);
        self::assertSame([$first, $second], array_keys($body['prices']));
        self::assertSame(
            ['date' => $this->day('-1 day'), 'avg' => 110, 'low' => 45, 'trend' => null, 'avg1' => 91, 'avg7' => 96, 'avg30' => null, 'reference' => 110],
            $body['prices'][$first],
        );
        self::assertIsArray($body['prices'][$second]);
        self::assertSame(self::PRICE_KEYS, array_keys($body['prices'][$second]));
        self::assertNull($body['prices'][$second]['reference']);
    }

    public function test_set_prices_of_an_unpriced_or_unknown_set_is_an_empty_object(): void
    {
        $this->loginAsMember();

        foreach ([self::UNKNOWN, $this->loadDemoSets()] as $setId) {
            $this->client->request('GET', '/api/pricing/sets/'.$setId.'/prices');
            self::assertResponseStatusCodeSame(200);
            self::assertSame('{"priceDate":null,"prices":{}}', $this->client->getResponse()->getContent());
        }
    }

    public function test_set_prices_of_a_malformed_set_id_is_not_found(): void
    {
        $this->loginAsMember();

        $this->client->request('GET', '/api/pricing/sets/not-a-uuid/prices');

        $this->assertProblem(404, 'not_found');
    }

    public function test_history_has_the_exact_shape(): void
    {
        $setId = $this->loadDemoSets();
        $printing = $this->printingIds($setId)[0];
        $this->price($printing, '-400 days', new Price(1, null, 1, null, null, null));
        $this->price($printing, '-10 days', new Price(100, 40, 130, 90, 95, 120));
        $this->price($printing, '-2 days', new Price(110, 45, 140, 91, 96, 121));
        static::getContainer()->get(PriceMappingRepository::class)->saveManual(
            PriceMapping::manual($printing, $setId, 'yugioh', ProductId::fromInt(990001), PriceVariant::Normal, new \DateTimeImmutable()),
        );
        $this->loginAsMember();

        $this->client->request('GET', '/api/pricing/printings/'.$printing.'/history');
        $body = $this->responseJson();

        self::assertResponseStatusCodeSame(200);
        self::assertSame(['latest', 'history', 'mapping'], array_keys($body));
        self::assertSame(
            ['date' => $this->day('-2 days'), 'avg' => 110, 'low' => 45, 'trend' => 140, 'avg1' => 91, 'avg7' => 96, 'avg30' => 121, 'reference' => 140],
            $body['latest'],
        );
        self::assertIsArray($body['history']);
        self::assertSame([$this->day('-10 days'), $this->day('-2 days')], array_column($body['history'], 'date'), '365 days by default, ascending');
        self::assertIsArray($body['history'][0]);
        self::assertSame(self::PRICE_KEYS, array_keys($body['history'][0]));
        self::assertSame(['origin' => 'manual'], $body['mapping']);

        $this->client->request('GET', '/api/pricing/printings/'.$printing.'/history?days=730');
        self::assertCount(3, $this->historyOf());
        $this->client->request('GET', '/api/pricing/printings/'.$printing.'/history?days=7');
        self::assertCount(1, $this->historyOf());
    }

    public function test_history_of_an_unknown_printing_is_empty_not_404(): void
    {
        $this->loginAsMember();

        $this->client->request('GET', '/api/pricing/printings/'.self::UNKNOWN.'/history');

        self::assertResponseStatusCodeSame(200);
        self::assertSame('{"latest":null,"history":[],"mapping":null}', $this->client->getResponse()->getContent());
    }

    public function test_history_of_a_mapped_but_unpriced_printing_has_only_the_mapping(): void
    {
        $printing = $this->printingIds($this->loadDemoSets())[0];
        $this->loginAsMember();

        $this->client->request('GET', '/api/pricing/printings/'.$printing.'/history');

        self::assertResponseStatusCodeSame(200);
        self::assertSame('{"latest":null,"history":[],"mapping":{"origin":"manual"}}', $this->client->getResponse()->getContent());
    }

    public function test_history_days_outside_7_to_730_is_422_invalid_days(): void
    {
        $this->loginAsMember();

        foreach (['6', '731', '0', '-1', 'abc', '', '7.5'] as $days) {
            $this->client->request('GET', '/api/pricing/printings/'.self::UNKNOWN.'/history?days='.$days);
            $this->assertProblem(422, 'invalid_days');
        }
    }

    public function test_history_of_a_malformed_printing_id_is_not_found(): void
    {
        $this->loginAsMember();

        $this->client->request('GET', '/api/pricing/printings/not-a-uuid/history');

        $this->assertProblem(404, 'not_found');
    }

    /**
     * @return array<mixed>
     */
    private function historyOf(): array
    {
        $history = $this->responseJson()['history'];
        self::assertIsArray($history);

        return $history;
    }

    /**
     * @return list<string>
     */
    private function printingIds(string $setId): array
    {
        /** @var list<PrintingView> $printings */
        $printings = static::getContainer()->get(QueryBus::class)->ask(new GetSetPrintings($setId));
        self::assertGreaterThanOrEqual(2, \count($printings));
        $ids = array_map(static fn (PrintingView $view): string => $view->printingId, $printings);

        // Every printing of the set is mapped, as the daily refresh would have done.
        static::getContainer()->get(MarketProductRepository::class)->replaceAll('yugioh', [new MarketProduct('yugioh', ProductId::fromInt(990001), 'Some card', 9901)]);
        $mappings = static::getContainer()->get(PriceMappingRepository::class);
        foreach ($printings as $printing) {
            $mappings->saveManual(PriceMapping::manual($printing->printingId, $setId, 'yugioh', ProductId::fromInt(990001), PriceVariant::Normal, new \DateTimeImmutable()));
        }

        return $ids;
    }

    private function price(string $printingId, string $when, Price $price): void
    {
        static::getContainer()->get(PriceRepository::class)->upsertMany([new DailyPrice($printingId, new \DateTimeImmutable($when), $price)]);
    }

    private function day(string $when): string
    {
        return (new \DateTimeImmutable($when))->format('Y-m-d');
    }
}

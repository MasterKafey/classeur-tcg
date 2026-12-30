<?php

declare(strict_types=1);

namespace App\Tests\Functional\Pricing;

use App\Catalog\Application\Command\ForceSetSync;
use App\Catalog\Application\Command\SyncSetList;
use App\Catalog\Application\Query\GetSetPrintings;
use App\Catalog\Application\Query\PrintingView;
use App\Catalog\Domain\GameCode;
use App\Catalog\Domain\Port\SetRepository;
use App\Pricing\Application\Command\RefreshPrices;
use App\Pricing\Domain\MappingOrigin;
use App\Pricing\Domain\MarketProduct;
use App\Pricing\Domain\Port\MarketProductRepository;
use App\Pricing\Domain\Port\PriceMappingRepository;
use App\Pricing\Domain\Port\PriceRepository;
use App\Pricing\Domain\Port\SetMarketLinkRepository;
use App\Pricing\Domain\PriceVariant;
use App\Pricing\Domain\ProductId;
use App\Pricing\Domain\SetMarketLink;
use App\Shared\Application\AsyncCommandBus;
use App\Shared\Application\CommandBus;
use App\Shared\Application\QueryBus;
use App\Shared\Infrastructure\Messenger\MessengerAsyncCommandBus;
use App\Tests\Functional\Catalog\CatalogApiTestCase;
use Symfony\Component\Messenger\Transport\InMemory\InMemoryTransport;

final class AdminPricingControllerTest extends CatalogApiTestCase
{
    private const UNKNOWN = '0197c4e0-5f3a-7b2c-9d1e-8a4b6c2d1e0f';

    public function test_routes_answer_401_without_session_and_403_to_a_member(): void
    {
        foreach ($this->routes() as [$method, $uri, $body]) {
            $this->send($method, $uri, $body);
            $this->assertProblem(401, 'unauthenticated');
        }

        $this->loginAsMember();
        foreach ($this->routes() as [$method, $uri, $body]) {
            $this->send($method, $uri, $body);
            $this->assertProblem(403, 'forbidden');
        }
    }

    public function test_refresh_is_accepted_and_queued(): void
    {
        $demo1 = $this->loadDemoSets();
        $this->loginAsAdmin();
        $this->postJson('/api/collection/followed-sets', ['setId' => $demo1]);
        self::assertResponseStatusCodeSame(204);

        $this->postJson('/api/admin/pricing/games/yugioh/refresh');

        self::assertResponseStatusCodeSame(202);
        // Queued commands run inline in tests (app.async_command_transport: sync): the fixture files are loaded
        // and the followed set is priced.
        self::assertTrue(static::getContainer()->get(MarketProductRepository::class)->exists('yugioh', 990001));
        $printingIds = array_map(static fn (PrintingView $view): string => $view->printingId, $this->printingsOf($demo1));
        self::assertNotSame([], static::getContainer()->get(PriceRepository::class)->latestFor($printingIds));
    }

    public function test_refresh_of_a_game_without_pricing_is_not_found(): void
    {
        $this->loginAsAdmin();

        $this->postJson('/api/admin/pricing/games/nope/refresh');

        $this->assertProblem(404, 'not_found');
    }

    public function test_manual_mapping_put_then_delete(): void
    {
        $printing = $this->printingsOf($this->loadDemoSets())[0];
        static::getContainer()->get(MarketProductRepository::class)->replaceAll('yugioh', [new MarketProduct('yugioh', ProductId::fromInt(990001), 'Some card', 9901)]);
        $mappings = static::getContainer()->get(PriceMappingRepository::class);
        $this->loginAsAdmin();
        $uri = '/api/admin/pricing/printings/'.$printing->printingId.'/mapping';

        $this->send('PUT', $uri, ['productId' => 990001, 'variant' => 'foil']);
        self::assertResponseStatusCodeSame(204);
        $mapping = $mappings->ofPrinting($printing->printingId);
        self::assertNotNull($mapping);
        self::assertSame(MappingOrigin::Manual, $mapping->origin());
        self::assertSame(PriceVariant::Foil, $mapping->variant());
        self::assertSame(990001, $mapping->productId()->toInt());

        $this->send('DELETE', $uri);
        self::assertResponseStatusCodeSame(204);
        self::assertNull($mappings->ofPrinting($printing->printingId));
    }

    public function test_manual_mapping_errors(): void
    {
        $printing = $this->printingsOf($this->loadDemoSets())[0];
        static::getContainer()->get(MarketProductRepository::class)->replaceAll('yugioh', [new MarketProduct('yugioh', ProductId::fromInt(990001), 'Some card', 9901)]);
        $this->loginAsAdmin();
        $uri = '/api/admin/pricing/printings/'.$printing->printingId.'/mapping';

        $this->send('PUT', $uri, ['productId' => 123, 'variant' => 'normal']);
        $this->assertProblem(404, 'market_product_not_found');
        $this->send('PUT', '/api/admin/pricing/printings/'.self::UNKNOWN.'/mapping', ['productId' => 990001, 'variant' => 'normal']);
        $this->assertProblem(404, 'printing_not_found');
        $this->send('PUT', '/api/admin/pricing/printings/not-a-uuid/mapping', ['productId' => 990001, 'variant' => 'normal']);
        $this->assertProblem(404, 'printing_not_found');
        $this->send('PUT', $uri, ['productId' => 0, 'variant' => 'normal']);
        $this->assertProblem(422, 'validation_failed');
        self::assertSame([['field' => 'productId', 'code' => 'invalid_product_id']], $this->responseJson()['violations']);
        $this->send('PUT', $uri, ['productId' => 990001, 'variant' => 'shiny']);
        $this->assertProblem(422, 'validation_failed');
        self::assertSame([['field' => 'variant', 'code' => 'invalid_variant']], $this->responseJson()['violations']);
    }

    public function test_set_expansion_link(): void
    {
        $demo1 = $this->loadDemoSets();
        $this->loginAsAdmin();

        $this->send('PUT', '/api/admin/pricing/sets/'.$demo1.'/expansion', ['expansionId' => 9901]);
        self::assertResponseStatusCodeSame(204);
        self::assertEquals(SetMarketLink::manual($demo1, 9901), static::getContainer()->get(SetMarketLinkRepository::class)->get($demo1));

        $this->send('PUT', '/api/admin/pricing/sets/'.self::UNKNOWN.'/expansion', ['expansionId' => 9901]);
        $this->assertProblem(404, 'not_found');
        $this->send('PUT', '/api/admin/pricing/sets/'.$demo1.'/expansion', ['expansionId' => 'x']);
        $this->assertProblem(422, 'validation_failed');
        self::assertSame([['field' => 'expansionId', 'code' => 'invalid_expansion_id']], $this->responseJson()['violations']);
    }

    public function test_an_expansion_id_beyond_a_32_bit_integer_is_a_validation_error_not_a_server_error(): void
    {
        $demo1 = $this->loadDemoSets();
        $this->loginAsAdmin();

        foreach ([2147483648, 9223372036854775807, 0, -1] as $expansionId) {
            $this->send('PUT', '/api/admin/pricing/sets/'.$demo1.'/expansion', ['expansionId' => $expansionId]);
            $this->assertProblem(422, 'validation_failed');
            self::assertSame([['field' => 'expansionId', 'code' => 'invalid_expansion_id']], $this->responseJson()['violations']);
        }
        self::assertNull(static::getContainer()->get(SetMarketLinkRepository::class)->get($demo1));

        $this->send('PUT', '/api/admin/pricing/sets/'.$demo1.'/expansion', ['expansionId' => 2147483647]);
        self::assertResponseStatusCodeSame(204);
    }

    public function test_set_pricing_read_lists_link_candidates_and_mappings(): void
    {
        $demo1 = $this->loadDemoSets();
        $printings = $this->printingsOf($demo1);
        $first = $printings[0];
        $name = $first->cardNames['en'];
        $this->loginAsAdmin();
        // The link is chosen first: queued refreshes run inline in tests and reload the fixture product list.
        $this->send('PUT', '/api/admin/pricing/sets/'.$demo1.'/expansion', ['expansionId' => 9902]);
        $products = static::getContainer()->get(MarketProductRepository::class);
        $products->replaceAll('yugioh', [
            new MarketProduct('yugioh', ProductId::fromInt(990001), $name, 9901),
            new MarketProduct('yugioh', ProductId::fromInt(990002), 'Other', 9901),
            new MarketProduct('yugioh', ProductId::fromInt(990003), $name, 9902),
            new MarketProduct('yugioh', ProductId::fromInt(990004), 'Zed', 9902),
        ]);
        $this->send('PUT', '/api/admin/pricing/printings/'.$first->printingId.'/mapping', ['productId' => 990003, 'variant' => 'foil']);

        $this->client->request('GET', '/api/admin/pricing/sets/'.$demo1);

        self::assertResponseStatusCodeSame(200);
        $json = $this->responseJson();
        self::assertSame(['expansionId' => 9902, 'origin' => 'manual'], $json['link']);
        self::assertSame(
            [
                ['expansionId' => 9901, 'matchedNames' => 1, 'productCount' => 2, 'sampleNames' => [$name, 'Other']],
                ['expansionId' => 9902, 'matchedNames' => 1, 'productCount' => 2, 'sampleNames' => [$name, 'Zed']],
            ],
            $json['candidates'],
        );
        /** @var list<array{printingId: string, cardNumber: string, englishName: string, rarityCode: string, finish: string, mapping: array<string, mixed>|null}> $rows */
        $rows = $json['printings'];
        self::assertCount(\count($printings), $rows);
        $byId = array_column($rows, null, 'printingId');
        self::assertSame(['productId' => 990003, 'productName' => $name, 'variant' => 'foil', 'origin' => 'manual'], $byId[$first->printingId]['mapping']);
        self::assertSame(['printingId', 'cardNumber', 'englishName', 'rarityCode', 'finish', 'mapping'], array_keys($rows[0]));
        // By card number (a card printed in two rarities appears twice, in rarity order).
        self::assertSame(
            ['001', '002', '003', '004', '005', '005', '006', '006', '007', '008', '009', '010', '011', '011', '012'],
            array_column($rows, 'cardNumber'),
        );
    }

    public function test_set_pricing_read_without_product_loaded_has_no_link_and_no_candidate(): void
    {
        $demo1 = $this->loadDemoSets();
        $this->loginAsAdmin();

        $this->client->request('GET', '/api/admin/pricing/sets/'.$demo1);

        self::assertResponseStatusCodeSame(200);
        $json = $this->responseJson();
        self::assertNull($json['link']);
        self::assertSame([], $json['candidates']);
        /** @var list<array<string, mixed>> $rows */
        $rows = $json['printings'];
        self::assertNotSame([], $rows);
        self::assertSame([null], array_values(array_unique(array_column($rows, 'mapping'), \SORT_REGULAR)));
    }

    public function test_set_pricing_read_of_an_unknown_set_is_not_found(): void
    {
        $this->loginAsAdmin();

        $this->client->request('GET', '/api/admin/pricing/sets/'.self::UNKNOWN);
        $this->assertProblem(404, 'not_found');
        $this->client->request('GET', '/api/admin/pricing/sets/not-a-uuid');
        $this->assertProblem(404, 'not_found');
    }

    public function test_expansion_products_are_listed_by_id_and_empty_when_unknown(): void
    {
        static::getContainer()->get(MarketProductRepository::class)->replaceAll('yugioh', [
            new MarketProduct('yugioh', ProductId::fromInt(990002), 'Beta', 9901),
            new MarketProduct('yugioh', ProductId::fromInt(990001), 'Alpha', 9901),
        ]);
        $this->loginAsAdmin();

        $this->client->request('GET', '/api/admin/pricing/games/yugioh/expansions/9901/products');
        self::assertResponseStatusCodeSame(200);
        self::assertSame([['productId' => 990001, 'name' => 'Alpha'], ['productId' => 990002, 'name' => 'Beta']], $this->responseList());
        $this->client->request('GET', '/api/admin/pricing/games/yugioh/expansions/1/products');
        self::assertResponseStatusCodeSame(200);
        self::assertSame([], $this->responseList());
        $this->client->request('GET', '/api/admin/pricing/games/nope/expansions/9901/products');
        $this->assertProblem(404, 'not_found');
    }

    public function test_changing_the_expansion_link_queues_a_refresh_of_the_set_and_unlinking_only_removes_a_manual_link(): void
    {
        $demo1 = $this->loadDemoSets();
        $links = static::getContainer()->get(SetMarketLinkRepository::class);
        $this->loginAsAdmin();
        $uri = '/api/admin/pricing/sets/'.$demo1.'/expansion';
        $transport = $this->queueOnTheAsyncTransport();

        $this->send('PUT', $uri, ['expansionId' => 9901]);
        self::assertResponseStatusCodeSame(204);
        self::assertEquals(SetMarketLink::manual($demo1, 9901), $links->get($demo1));
        self::assertSame([[$demo1]], $this->queuedRefreshes($transport));

        $this->send('DELETE', $uri);
        self::assertResponseStatusCodeSame(204);
        self::assertNull($links->get($demo1));
        self::assertSame([[$demo1]], $this->queuedRefreshes($transport));

        $links->save(SetMarketLink::heuristic($demo1, 9902));
        $this->send('DELETE', $uri);
        self::assertResponseStatusCodeSame(204);
        self::assertEquals(SetMarketLink::heuristic($demo1, 9902), $links->get($demo1));
        self::assertSame([[$demo1]], $this->queuedRefreshes($transport));

        $this->send('DELETE', '/api/admin/pricing/sets/'.self::UNKNOWN.'/expansion');
        $this->assertProblem(404, 'not_found');
        self::assertSame([], $this->queuedRefreshes($transport));
    }

    public function test_an_edition_the_game_does_not_declare_is_refused_and_a_game_without_edition_lists_none(): void
    {
        $bus = static::getContainer()->get(CommandBus::class);
        $bus->dispatch(new SyncSetList('pokemon'));
        $set = static::getContainer()->get(SetRepository::class)->findByCode(GameCode::fromString('pokemon'), 'PKD');
        self::assertNotNull($set);
        $setId = $set->id()->toString();
        $bus->dispatch(new ForceSetSync($setId));
        $links = static::getContainer()->get(SetMarketLinkRepository::class);
        $links->save(SetMarketLink::manual($setId, 9960));
        $this->loginAsAdmin();

        $this->send('PUT', '/api/admin/pricing/sets/'.$setId.'/expansion', ['expansionId' => 9961, 'edition' => 'beta']);
        $this->assertProblem(422, 'unknown_edition');
        $this->send('DELETE', '/api/admin/pricing/sets/'.$setId.'/expansion?edition=beta');
        $this->assertProblem(422, 'unknown_edition');
        self::assertEquals(SetMarketLink::manual($setId, 9960), $links->get($setId));
        self::assertNull($links->get($setId, 'beta'));

        $this->client->request('GET', '/api/admin/pricing/sets/'.$setId);
        self::assertResponseStatusCodeSame(200);
        self::assertSame([], $this->responseJson()['editions']);
    }

    /**
     * Tests run queued commands inline (transport "sync"): this one queues for real on the in-memory "async"
     * transport, and keeps the container between requests so that the queue can be read (it is emptied by each request).
     */
    private function queueOnTheAsyncTransport(): InMemoryTransport
    {
        $container = static::getContainer();
        $this->client->disableReboot();
        $container->set(AsyncCommandBus::class, new MessengerAsyncCommandBus($container->get('command.bus'), 'async'));
        $transport = $container->get('messenger.transport.async');
        self::assertInstanceOf(InMemoryTransport::class, $transport);

        return $transport;
    }

    /**
     * @return list<list<string>|null> the set ids of each RefreshPrices message queued
     */
    private function queuedRefreshes(InMemoryTransport $transport): array
    {
        $queued = [];
        foreach ($transport->getSent() as $envelope) {
            $message = $envelope->getMessage();
            if ($message instanceof RefreshPrices) {
                $queued[] = $message->setIds;
            }
        }

        return $queued;
    }

    /**
     * @return list<array{string, string, array<string, mixed>|null}>
     */
    private function routes(): array
    {
        return [
            ['POST', '/api/admin/pricing/games/yugioh/refresh', null],
            ['PUT', '/api/admin/pricing/printings/'.self::UNKNOWN.'/mapping', ['productId' => 1, 'variant' => 'normal']],
            ['DELETE', '/api/admin/pricing/printings/'.self::UNKNOWN.'/mapping', null],
            ['PUT', '/api/admin/pricing/sets/'.self::UNKNOWN.'/expansion', ['expansionId' => 1]],
            ['DELETE', '/api/admin/pricing/sets/'.self::UNKNOWN.'/expansion', null],
            ['GET', '/api/admin/pricing/sets/'.self::UNKNOWN, null],
            ['GET', '/api/admin/pricing/games/yugioh/expansions/1/products', null],
        ];
    }

    /**
     * @param array<string, mixed>|null $body
     */
    private function send(string $method, string $uri, ?array $body = null): void
    {
        $this->client->request($method, $uri, server: ['CONTENT_TYPE' => 'application/json'], content: json_encode($body ?? new \stdClass(), \JSON_THROW_ON_ERROR));
    }

    /**
     * @return list<PrintingView>
     */
    private function printingsOf(string $setId): array
    {
        /** @var list<PrintingView> $printings */
        $printings = static::getContainer()->get(QueryBus::class)->ask(new GetSetPrintings($setId));
        self::assertNotSame([], $printings);

        return $printings;
    }
}

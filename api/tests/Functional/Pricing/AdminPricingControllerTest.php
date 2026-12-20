<?php

declare(strict_types=1);

namespace App\Tests\Functional\Pricing;

use App\Catalog\Application\Query\GetSetPrintings;
use App\Catalog\Application\Query\PrintingView;
use App\Pricing\Domain\MappingOrigin;
use App\Pricing\Domain\MarketProduct;
use App\Pricing\Domain\Port\MarketProductRepository;
use App\Pricing\Domain\Port\PriceMappingRepository;
use App\Pricing\Domain\Port\PriceRepository;
use App\Pricing\Domain\Port\SetMarketLinkRepository;
use App\Pricing\Domain\PriceVariant;
use App\Pricing\Domain\ProductId;
use App\Pricing\Domain\SetMarketLink;
use App\Shared\Application\QueryBus;
use App\Tests\Functional\Catalog\CatalogApiTestCase;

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

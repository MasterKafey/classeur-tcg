<?php

declare(strict_types=1);

namespace App\Tests\Functional\Catalog;

final class AdminNameCorrectionsTest extends CatalogApiTestCase
{
    private const UNKNOWN = '0197c4e0-5f3a-7b2c-9d1e-8a4b6c2d1e0f';

    public function test_admin_routes_are_401_then_403(): void
    {
        $routes = [
            ['GET', '/api/admin/catalog/name-corrections'],
            ['POST', '/api/admin/catalog/name-corrections/'.self::UNKNOWN.'/accept'],
            ['POST', '/api/admin/catalog/name-corrections/'.self::UNKNOWN.'/reject'],
            ['PUT', '/api/admin/catalog/cards/'.self::UNKNOWN.'/names/fr'],
        ];
        foreach ($routes as [$method, $uri]) {
            $this->client->request($method, $uri, server: ['CONTENT_TYPE' => 'application/json'], content: '{}');
            $this->assertProblem(401, 'unauthenticated');
        }
        $this->loginAsMember();
        foreach ($routes as [$method, $uri]) {
            $this->client->request($method, $uri, server: ['CONTENT_TYPE' => 'application/json'], content: '{}');
            $this->assertProblem(403, 'forbidden');
        }
    }

    public function test_invalid_status_and_page_are_422(): void
    {
        $this->loginAsAdmin();

        foreach (['status=nope', 'status=', 'status=ALL'] as $query) {
            $this->client->request('GET', '/api/admin/catalog/name-corrections?'.$query);
            $this->assertProblem(422, 'invalid_status');
        }
        foreach (['page=0', 'page=-1', 'page=abc', 'page=1.5', 'page='] as $query) {
            $this->client->request('GET', '/api/admin/catalog/name-corrections?'.$query);
            $this->assertProblem(422, 'invalid_page');
        }
        $this->client->request('GET', '/api/admin/catalog/name-corrections?status=rejected&page=2');
        self::assertResponseStatusCodeSame(200);
        self::assertSame(2, $this->responseJson()['page']);
    }

    public function test_direct_correction(): void
    {
        $setId = $this->loadDemoSets();
        $this->loginAsAdmin();
        $this->client->request('GET', '/api/catalog/sets/'.$setId);
        $cards = $this->responseJson()['cards'];
        self::assertIsArray($cards);
        self::assertIsArray($cards[0]);
        $cardId = $cards[0]['id'];
        self::assertIsString($cardId);

        $this->putJson('/api/admin/catalog/cards/'.$cardId.'/names/fr', ['name' => ' Dragon Blanc ']);
        self::assertResponseStatusCodeSame(204);
        $this->client->request('GET', '/api/catalog/sets/'.$setId);
        $cards = $this->responseJson()['cards'];
        self::assertIsArray($cards);
        self::assertIsArray($cards[0]);
        self::assertIsArray($cards[0]['names']);
        self::assertSame('Dragon Blanc', $cards[0]['names']['fr']);

        $this->putJson('/api/admin/catalog/cards/'.$cardId.'/names/fr', ['name' => '  ']);
        $this->assertProblem(422, 'invalid_name');
        $this->putJson('/api/admin/catalog/cards/'.$cardId.'/names/fr');
        $this->assertProblem(422, 'invalid_name');
        $this->putJson('/api/admin/catalog/cards/'.$cardId.'/names/xx', ['name' => 'Nom']);
        $this->assertProblem(422, 'invalid_language');
        $this->putJson('/api/admin/catalog/cards/'.self::UNKNOWN.'/names/fr', ['name' => 'Nom']);
        $this->assertProblem(404, 'not_found');
        $this->putJson('/api/admin/catalog/cards/not-a-uuid/names/fr', ['name' => 'Nom']);
        $this->assertProblem(404, 'not_found');
    }

    /**
     * @param array<string, mixed>|null $body
     */
    private function putJson(string $uri, ?array $body = null): void
    {
        $this->client->request('PUT', $uri, server: ['CONTENT_TYPE' => 'application/json'], content: json_encode($body ?? new \stdClass(), \JSON_THROW_ON_ERROR));
    }
}

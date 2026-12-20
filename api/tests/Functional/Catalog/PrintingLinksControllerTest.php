<?php

declare(strict_types=1);

namespace App\Tests\Functional\Catalog;

final class PrintingLinksControllerTest extends CatalogApiTestCase
{
    private function printingId(string $setId): string
    {
        $body = $this->postJson('/api/catalog/sets/'.$setId.'/quick-entry', ['text' => '001']);
        self::assertIsArray($body['lines']);
        self::assertIsArray($body['lines'][0]);
        self::assertIsString($body['lines'][0]['printingId']);

        return $body['lines'][0]['printingId'];
    }

    public function test_requires_a_session(): void
    {
        $this->client->request('GET', '/api/catalog/printings/0197c4e0-5f3a-7b2c-9d1e-8a4b6c2d1e0f/links?language=fr');

        $this->assertProblem(401, 'unauthenticated');
    }

    public function test_gives_the_two_links(): void
    {
        $setId = $this->loadDemoSets();
        $this->loginAsMember();
        $printingId = $this->printingId($setId);

        $this->client->request('GET', '/api/catalog/printings/'.$printingId.'/links?language=fr');
        $body = $this->responseJson();

        self::assertResponseStatusCodeSame(200);
        self::assertSame(['cardmarketUrl', 'ebayUrl'], array_keys($body));
        self::assertIsString($body['cardmarketUrl']);
        self::assertIsString($body['ebayUrl']);
        self::assertStringStartsWith('https://www.cardmarket.com/fr/YuGiOh/Products/Search?searchString=', $body['cardmarketUrl']);
        self::assertStringContainsString('_nkw=DEMO1-FR001', $body['ebayUrl']);
    }

    public function test_unknown_printing_is_404(): void
    {
        $this->loginAsMember();

        $this->client->request('GET', '/api/catalog/printings/0197c4e0-5f3a-7b2c-9d1e-8a4b6c2d1e0f/links?language=fr');

        $this->assertProblem(404, 'printing_not_found');
    }

    public function test_language_outside_the_six_is_422(): void
    {
        $setId = $this->loadDemoSets();
        $this->loginAsMember();
        $printingId = $this->printingId($setId);

        foreach (['?language=jp', '?language=', ''] as $query) {
            $this->client->request('GET', '/api/catalog/printings/'.$printingId.'/links'.$query);
            $this->assertProblem(422, 'invalid_language');
        }
    }
}

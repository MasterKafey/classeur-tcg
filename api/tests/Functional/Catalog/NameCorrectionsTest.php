<?php

declare(strict_types=1);

namespace App\Tests\Functional\Catalog;

final class NameCorrectionsTest extends CatalogApiTestCase
{
    private const UNKNOWN = '0197c4e0-5f3a-7b2c-9d1e-8a4b6c2d1e0f';

    /**
     * @return array{id: string, name: string}
     */
    private function firstCard(string $setId): array
    {
        $this->client->request('GET', '/api/catalog/sets/'.$setId);
        $set = $this->responseJson();
        self::assertIsArray($set['cards']);
        $card = $set['cards'][0];
        self::assertIsArray($card);
        self::assertIsArray($card['names']);
        self::assertIsString($card['id']);
        self::assertIsString($card['names']['en']);

        return ['id' => $card['id'], 'name' => $card['names']['en']];
    }

    public function test_propose_list_accept_changes_the_set_name(): void
    {
        $setId = $this->loadDemoSets();
        $this->loginAsMember();
        $memberSession = $this->sessionCookie();
        $card = $this->firstCard($setId);
        $frBefore = $this->namesOf($setId)['fr'] ?? null;

        $this->postJson('/api/catalog/cards/'.$card['id'].'/name-corrections', ['language' => 'fr', 'name' => '  Magicien Sombre ']);
        self::assertResponseStatusCodeSame(201);
        $id = $this->responseJson()['id'];
        self::assertIsString($id);

        $this->client->request('GET', '/api/me/name-corrections');
        self::assertResponseStatusCodeSame(200);
        $mine = $this->responseList();
        self::assertCount(1, $mine);
        self::assertIsArray($mine[0]);
        self::assertSame('Magicien Sombre', $mine[0]['proposedName']);
        self::assertSame('pending', $mine[0]['status']);

        // Nothing changed in the catalogue yet.
        self::assertSame($frBefore, $this->namesOf($setId)['fr'] ?? null);

        $this->loginAsAdmin();
        $this->client->request('GET', '/api/admin/catalog/name-corrections');
        self::assertResponseStatusCodeSame(200);
        $page = $this->responseJson();
        self::assertSame(1, $page['total']);
        self::assertSame(1, $page['page']);
        self::assertSame(20, $page['perPage']);
        self::assertIsArray($page['items']);
        self::assertIsArray($page['items'][0]);
        self::assertSame($id, $page['items'][0]['id']);
        self::assertSame('Jean', $page['items'][0]['proposedByName']);

        $this->postJson('/api/admin/catalog/name-corrections/'.$id.'/accept', ['name' => 'Magicien des Ténèbres']);
        self::assertResponseStatusCodeSame(204);
        self::assertSame('Magicien des Ténèbres', $this->namesOf($setId)['fr']);

        $this->postJson('/api/admin/catalog/name-corrections/'.$id.'/accept');
        $this->assertProblem(409, 'correction_decided');
        $this->postJson('/api/admin/catalog/name-corrections/'.$id.'/reject');
        $this->assertProblem(409, 'correction_decided');

        $this->client->request('GET', '/api/admin/catalog/name-corrections?status=accepted');
        self::assertSame(1, $this->responseJson()['total']);
        $this->client->request('GET', '/api/admin/catalog/name-corrections');
        self::assertSame(0, $this->responseJson()['total']);
        $this->client->request('GET', '/api/admin/catalog/name-corrections?status=all');
        self::assertSame(1, $this->responseJson()['total']);

        $this->useSession($memberSession);
    }

    public function test_proposal_on_a_card_of_a_set_the_user_does_not_follow_is_201(): void
    {
        $setId = $this->loadDemoSets();
        $this->loginAsMember();
        $this->client->request('GET', '/api/collection/followed-sets');
        self::assertResponseStatusCodeSame(200);
        self::assertSame([], $this->responseList(), 'the user follows no set');
        $card = $this->firstCard($setId);

        $this->postJson('/api/catalog/cards/'.$card['id'].'/name-corrections', ['language' => 'de', 'name' => 'Ein Name']);

        self::assertResponseStatusCodeSame(201);
    }

    public function test_accept_with_an_invalid_adjusted_name_is_422_and_stays_pending(): void
    {
        $setId = $this->loadDemoSets();
        $this->loginAsMember();
        $memberSession = $this->sessionCookie();
        $card = $this->firstCard($setId);
        $this->postJson('/api/catalog/cards/'.$card['id'].'/name-corrections', ['language' => 'de', 'name' => 'Ein Name']);
        $id = $this->responseJson()['id'];
        self::assertIsString($id);

        $this->loginAsAdmin();
        foreach (['   ', str_repeat('a', 101)] as $name) {
            $this->postJson('/api/admin/catalog/name-corrections/'.$id.'/accept', ['name' => $name]);
            $this->assertProblem(422, 'invalid_name');
        }
        $this->client->request('GET', '/api/admin/catalog/name-corrections');
        $page = $this->responseJson();
        self::assertSame(1, $page['total']);
        self::assertIsArray($page['items']);
        self::assertIsArray($page['items'][0]);
        self::assertSame('pending', $page['items'][0]['status']);
        $this->useSession($memberSession);
    }

    public function test_reject_leaves_the_name_untouched(): void
    {
        $setId = $this->loadDemoSets();
        $this->loginAsMember();
        $memberSession = $this->sessionCookie();
        $card = $this->firstCard($setId);
        $frBefore = $this->namesOf($setId)['fr'] ?? null;
        $this->postJson('/api/catalog/cards/'.$card['id'].'/name-corrections', ['language' => 'fr', 'name' => 'Faux nom']);
        $id = $this->responseJson()['id'];
        self::assertIsString($id);

        $this->loginAsAdmin();
        $this->postJson('/api/admin/catalog/name-corrections/'.$id.'/reject');
        self::assertResponseStatusCodeSame(204);
        self::assertSame($frBefore, $this->namesOf($setId)['fr'] ?? null);

        $this->postJson('/api/admin/catalog/name-corrections/'.self::UNKNOWN.'/reject');
        $this->assertProblem(404, 'not_found');
        $this->postJson('/api/admin/catalog/name-corrections/not-a-uuid/accept');
        $this->assertProblem(404, 'not_found');
        $this->useSession($memberSession);
    }

    public function test_propose_errors(): void
    {
        $setId = $this->loadDemoSets();
        $this->loginAsMember();
        $card = $this->firstCard($setId);
        $uri = '/api/catalog/cards/'.$card['id'].'/name-corrections';

        $this->postJson('/api/catalog/cards/'.self::UNKNOWN.'/name-corrections', ['language' => 'fr', 'name' => 'Nom']);
        $this->assertProblem(404, 'not_found');
        $this->postJson('/api/catalog/cards/not-a-uuid/name-corrections', ['language' => 'fr', 'name' => 'Nom']);
        $this->assertProblem(404, 'not_found');
        $this->postJson($uri, ['language' => 'fr', 'name' => '   ']);
        $this->assertProblem(422, 'invalid_name');
        $this->postJson($uri, ['language' => 'fr']);
        $this->assertProblem(422, 'invalid_name');
        $this->postJson($uri, ['language' => 'xx', 'name' => 'Nom']);
        $this->assertProblem(422, 'invalid_language');
        $this->postJson($uri, ['language' => 'en', 'name' => $card['name']]);
        $this->assertProblem(422, 'same_name');

        $this->postJson($uri, ['language' => 'fr', 'name' => 'Nom']);
        self::assertResponseStatusCodeSame(201);
        $this->postJson($uri, ['language' => 'fr', 'name' => 'Autre nom']);
        $this->assertProblem(409, 'correction_pending');
    }

    public function test_anonymous_gets_401(): void
    {
        $this->postJson('/api/catalog/cards/'.self::UNKNOWN.'/name-corrections', ['language' => 'fr', 'name' => 'Nom']);
        $this->assertProblem(401, 'unauthenticated');
        $this->client->request('GET', '/api/me/name-corrections');
        $this->assertProblem(401, 'unauthenticated');
    }

    public function test_the_21st_proposal_of_the_hour_is_429(): void
    {
        $setId = $this->loadDemoSets();
        $this->loginAsMember();
        $uri = '/api/catalog/cards/'.$this->firstCard($setId)['id'].'/name-corrections';

        // Every attempt counts, valid or not (here: a pending duplicate after the first).
        for ($i = 0; $i < 20; ++$i) {
            $this->postJson($uri, ['language' => 'fr', 'name' => 'Nom '.$i]);
            self::assertNotSame(429, $this->client->getResponse()->getStatusCode());
        }
        $this->postJson($uri, ['language' => 'de', 'name' => 'Name']);
        $this->assertProblem(429, 'too_many_requests');
        // In seconds, from the limiter: at most the one-hour window.
        $retryAfter = $this->client->getResponse()->headers->get('Retry-After');
        self::assertNotNull($retryAfter);
        self::assertMatchesRegularExpression('/^\d+$/', $retryAfter);
        self::assertGreaterThanOrEqual(1, (int) $retryAfter);
        self::assertLessThanOrEqual(3600, (int) $retryAfter);
    }

    /**
     * @return array<string, string>
     */
    private function namesOf(string $setId): array
    {
        $this->client->request('GET', '/api/catalog/sets/'.$setId);
        $set = $this->responseJson();
        self::assertIsArray($set['cards']);
        $card = $set['cards'][0];
        self::assertIsArray($card);
        self::assertIsArray($card['names']);

        /** @var array<string, string> $names */
        $names = $card['names'];

        return $names;
    }
}

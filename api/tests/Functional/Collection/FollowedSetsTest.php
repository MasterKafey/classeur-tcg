<?php

declare(strict_types=1);

namespace App\Tests\Functional\Collection;

use App\Catalog\Domain\GameCode;
use App\Catalog\Domain\Port\SetDemandRepository;
use App\Catalog\Domain\Port\SetRepository;
use App\Catalog\Domain\Set;
use App\Catalog\Domain\SetId;
use App\Collection\Domain\FollowedSet;
use App\Collection\Domain\Port\FollowedSetRepository;
use App\Tests\Functional\Catalog\CatalogApiTestCase;

final class FollowedSetsTest extends CatalogApiTestCase
{
    private const URI = '/api/collection/followed-sets';

    public function test_anonymous_gets_401_on_every_route(): void
    {
        $this->client->request('GET', self::URI);
        $this->assertProblem(401, 'unauthenticated');

        $this->postJson(self::URI, ['setId' => SetId::generate()->toString()]);
        $this->assertProblem(401, 'unauthenticated');

        $this->deleteFollowed(SetId::generate()->toString());
        $this->assertProblem(401, 'unauthenticated');
    }

    public function test_follow_records_the_set_registers_the_demand_and_lists_it_with_its_status(): void
    {
        $demo1 = $this->loadDemoSets();
        $this->loginAsMember();

        $this->postJson(self::URI, ['setId' => $demo1]);

        self::assertResponseStatusCodeSame(204);
        self::assertTrue(static::getContainer()->get(SetDemandRepository::class)->hasDemand(SetId::fromString($demo1)));
        $this->client->request('GET', self::URI);
        self::assertResponseStatusCodeSame(200);
        $list = $this->responseList();
        self::assertCount(1, $list);
        self::assertIsArray($list[0]);
        self::assertEqualsCanonicalizing(['id', 'game', 'code', 'name', 'releaseDate', 'declaredCardCount', 'status', 'regionalCodes', 'region', 'followedAt', 'cover'], array_keys($list[0]));
        self::assertSame($demo1, $list[0]['id']);
        self::assertSame('DEMO1', $list[0]['code']);
        self::assertSame('ready', $list[0]['status']);
        self::assertIsString($list[0]['followedAt']);
        self::assertNotFalse(\DateTimeImmutable::createFromFormat(\DATE_ATOM, $list[0]['followedAt']));
    }

    public function test_followed_sets_carry_cover(): void
    {
        $demo1 = $this->loadDemoSets();
        $this->loginAsMember();
        $this->postJson(self::URI, ['setId' => $demo1]);
        // A listed set (never synchronised) has no cover.
        $listed = Set::list(SetId::generate(), GameCode::fromString('yugioh'), 'NOCOV', 'No cover yet', null, 5, 'ref', new \DateTimeImmutable());
        static::getContainer()->get(SetRepository::class)->save($listed);
        static::getContainer()->get(FollowedSetRepository::class)->add(new FollowedSet($this->currentUserId(), $listed->id()->toString(), new \DateTimeImmutable()));

        $this->client->request('GET', self::URI);

        self::assertResponseStatusCodeSame(200);
        $byCode = [];
        foreach ($this->responseList() as $set) {
            self::assertIsArray($set);
            self::assertIsString($set['code']);
            $byCode[$set['code']] = $set;
        }
        $cover = $byCode['DEMO1']['cover'];
        self::assertIsArray($cover);
        self::assertCount(3, $cover);
        foreach ($cover as $card) {
            self::assertIsArray($card);
            self::assertEqualsCanonicalizing(['imageUrl', 'rarity', 'number'], array_keys($card));
            self::assertIsString($card['imageUrl']);
            self::assertStringStartsWith('/api/catalog/images/', $card['imageUrl']);
        }
        self::assertSame([], $byCode['NOCOV']['cover']);
    }

    public function test_following_a_listed_set_queues_its_synchronisation(): void
    {
        $this->loadDemoSets();
        $demo2 = $this->setIdOf('DEMO2');
        $this->loginAsMember();

        $this->postJson(self::URI, ['setId' => $demo2]);
        self::assertResponseStatusCodeSame(204);

        $this->client->request('GET', self::URI);
        $list = $this->responseList();
        self::assertIsArray($list[0]);
        // Queued commands run inline in tests: the fixture source has loaded it.
        self::assertSame('ready', $list[0]['status']);
    }

    public function test_follow_twice_is_idempotent_and_returns_204_both_times(): void
    {
        $demo1 = $this->loadDemoSets();
        $this->loginAsMember();

        $this->postJson(self::URI, ['setId' => $demo1]);
        self::assertResponseStatusCodeSame(204);
        $this->postJson(self::URI, ['setId' => strtoupper($demo1)]);
        self::assertResponseStatusCodeSame(204);

        $this->client->request('GET', self::URI);
        self::assertCount(1, $this->responseList());
    }

    public function test_list_is_sorted_by_name_ascending(): void
    {
        $demo1 = $this->loadDemoSets();
        $demo2 = $this->setIdOf('DEMO2');
        $this->loginAsMember();
        $this->postJson(self::URI, ['setId' => $demo2]);
        $this->postJson(self::URI, ['setId' => $demo1]);

        $this->client->request('GET', self::URI);

        $names = array_map(static fn (mixed $set): string => \is_array($set) && \is_string($set['name']) ? $set['name'] : '', $this->responseList());
        self::assertCount(2, $names);
        $sorted = $names;
        usort($sorted, strcasecmp(...));
        self::assertSame($sorted, $names);
    }

    public function test_follow_unknown_set_fails_not_found(): void
    {
        $this->loginAsMember();

        $this->postJson(self::URI, ['setId' => SetId::generate()->toString()]);

        $this->assertProblem(404, 'not_found');
        $this->client->request('GET', self::URI);
        self::assertSame([], $this->responseList());
    }

    public function test_follow_with_a_missing_or_malformed_set_id_is_a_validation_error(): void
    {
        $this->loginAsMember();

        foreach ([null, ['setId' => 'not-a-uuid'], ['setId' => 12], ['setId' => '']] as $body) {
            $this->postJson(self::URI, $body);

            self::assertResponseStatusCodeSame(422);
            self::assertSame(['field' => 'setId', 'code' => 'invalid_set_id'], $this->firstViolation());
        }
    }

    public function test_301st_follow_fails_with_follow_limit_reached(): void
    {
        $demo1 = $this->loadDemoSets();
        $this->loginAsMember();
        $this->client->request('GET', '/api/me');
        $userId = $this->responseJson()['id'];
        self::assertIsString($userId);
        $followed = static::getContainer()->get(FollowedSetRepository::class);
        for ($i = 1; $i <= 300; ++$i) {
            $followed->add(new FollowedSet($userId, SetId::generate()->toString(), new \DateTimeImmutable()));
        }

        $this->postJson(self::URI, ['setId' => $demo1]);

        $this->assertProblem(409, 'follow_limit_reached');
        self::assertSame(300, $followed->countForUser($userId));
        self::assertFalse(static::getContainer()->get(SetDemandRepository::class)->hasDemand(SetId::fromString($demo1)));
    }

    public function test_follow_rate_limit_returns_429(): void
    {
        $demo1 = $this->loadDemoSets();
        $this->loginAsMember();
        // 30 attempts an hour: the 30th is accepted, the 31st is not (sending them all is not needed).
        $limiter = static::getContainer()->get('limiter.follow_set');
        self::assertTrue($limiter->create($this->currentUserId())->consume(29)->isAccepted());

        $this->postJson(self::URI, ['setId' => $demo1]);
        self::assertResponseStatusCodeSame(204);
        $this->postJson(self::URI, ['setId' => '0197c4e0-5f3a-7b2c-9d1e-8a4b6c2d1e0f']);

        $this->assertProblem(429, 'too_many_requests');
        self::assertResponseHasHeader('Retry-After');
    }

    public function test_following_again_a_followed_set_does_not_use_the_budget(): void
    {
        $demo1 = $this->loadDemoSets();
        $this->loginAsMember();
        $this->postJson(self::URI, ['setId' => $demo1]);
        self::assertResponseStatusCodeSame(204);

        for ($attempt = 1; $attempt <= 40; ++$attempt) {
            $this->postJson(self::URI, ['setId' => strtoupper($demo1)]);
            self::assertResponseStatusCodeSame(204);
        }

        // One attempt counted (the first follow): 29 remain.
        $limit = static::getContainer()->get('limiter.follow_set')->create($this->currentUserId())->consume(0);
        self::assertSame(29, $limit->getRemainingTokens());
    }

    public function test_unfollow_does_not_use_the_follow_budget(): void
    {
        $demo1 = $this->loadDemoSets();
        $this->loginAsMember();
        self::assertTrue(static::getContainer()->get('limiter.follow_set')->create($this->currentUserId())->consume(30)->isAccepted());

        $this->deleteFollowed($demo1);

        self::assertResponseStatusCodeSame(204);
    }

    public function test_unfollow_withdraws_demand_and_is_idempotent(): void
    {
        $demo1 = $this->loadDemoSets();
        $this->loginAsMember();
        $this->postJson(self::URI, ['setId' => $demo1]);

        $this->deleteFollowed($demo1);
        self::assertResponseStatusCodeSame(204);
        $this->deleteFollowed($demo1);
        self::assertResponseStatusCodeSame(204);

        self::assertFalse(static::getContainer()->get(SetDemandRepository::class)->hasDemand(SetId::fromString($demo1)));
        $this->client->request('GET', self::URI);
        self::assertSame([], $this->responseList());
    }

    public function test_delete_followed_set_with_json_content_type_and_empty_body_is_204(): void
    {
        $demo1 = $this->loadDemoSets();
        $this->loginAsMember();
        $this->postJson(self::URI, ['setId' => $demo1]);

        $this->client->request('DELETE', self::URI.'/'.$demo1, server: ['CONTENT_TYPE' => 'application/json'], content: '');

        self::assertResponseStatusCodeSame(204);
    }

    public function test_unfollow_a_malformed_set_id_is_not_found(): void
    {
        $this->loginAsMember();

        $this->deleteFollowed('not-a-uuid');

        $this->assertProblem(404, 'not_found');
    }

    public function test_the_list_only_shows_the_sets_of_the_user(): void
    {
        $demo1 = $this->loadDemoSets();
        $this->registerAndConfirm('autre@exemple.fr');
        $this->login('autre@exemple.fr');
        $this->postJson(self::URI, ['setId' => $demo1]);
        $this->postJson('/api/auth/logout');

        $this->loginAsMember();

        $this->client->request('GET', self::URI);
        self::assertSame([], $this->responseList());
    }

    public function test_export_contains_followed_sets_only_for_the_user(): void
    {
        $demo1 = $this->loadDemoSets();
        $this->registerAndConfirm('autre@exemple.fr');
        $this->login('autre@exemple.fr');
        $this->postJson(self::URI, ['setId' => $this->setIdOf('DEMO2')]);
        $this->postJson('/api/auth/logout');
        $this->loginAsMember();
        $this->postJson(self::URI, ['setId' => $demo1]);

        $this->client->request('GET', '/api/me/export');

        self::assertResponseStatusCodeSame(200);
        $export = $this->responseJson();
        self::assertIsArray($export['collection'] ?? null);
        $followedSets = $export['collection']['followedSets'] ?? null;
        self::assertIsArray($followedSets);
        self::assertCount(1, $followedSets);
        self::assertIsArray($followedSets[0]);
        self::assertSame(['game', 'code', 'name'], array_keys($followedSets[0]));
        self::assertSame(['yugioh', 'DEMO1'], [$followedSets[0]['game'], $followedSets[0]['code']]);
    }

    private function deleteFollowed(string $setId): void
    {
        $this->client->request('DELETE', self::URI.'/'.$setId, server: ['CONTENT_TYPE' => 'application/json']);
    }

    private function setIdOf(string $code): string
    {
        $set = static::getContainer()->get(SetRepository::class)->findByCode(GameCode::fromString('yugioh'), $code);
        self::assertNotNull($set);

        return $set->id()->toString();
    }
}

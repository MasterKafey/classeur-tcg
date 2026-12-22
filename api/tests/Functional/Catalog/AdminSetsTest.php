<?php

declare(strict_types=1);

namespace App\Tests\Functional\Catalog;

use App\Catalog\Domain\GameCode;
use App\Catalog\Domain\Port\SetDemandRepository;
use App\Catalog\Domain\Port\SetRepository;
use App\Catalog\Domain\Set;
use App\Catalog\Domain\SetId;

final class AdminSetsTest extends CatalogApiTestCase
{
    private const FOLLOWER_A = '0199aaaa-bbbb-7ccc-8ddd-eeeeffff0001';
    private const FOLLOWER_B = '0199aaaa-bbbb-7ccc-8ddd-eeeeffff0002';

    private function addSet(string $code, string $name, ?string $release): Set
    {
        $set = Set::list(SetId::generate(), GameCode::fromString('yugioh'), $code, $name, null === $release ? null : new \DateTimeImmutable($release), 10, $name, new \DateTimeImmutable('2026-01-01 00:00:00+00:00'));
        static::getContainer()->get(SetRepository::class)->save($set);

        return $set;
    }

    public function test_access_is_restricted_to_administrators(): void
    {
        $this->client->request('GET', '/api/admin/catalog/games/yugioh/sets');
        $this->assertProblem(401, 'unauthenticated');

        $this->loginAsMember();
        $this->client->request('GET', '/api/admin/catalog/games/yugioh/sets');
        $this->assertProblem(403, 'forbidden');
    }

    public function test_default_list_is_followed_or_enabled_sets_newest_first_with_followers(): void
    {
        $old = $this->addSet('OLD', 'Old Set', '2020-01-01');
        $new = $this->addSet('NEW', 'New Set', '2024-01-01');
        $enabled = $this->addSet('ENA', 'Enabled Set', '2022-01-01');
        $enabled->enable(true);
        static::getContainer()->get(SetRepository::class)->save($enabled);
        $this->addSet('NOBODY', 'Nobody Set', '2025-01-01');
        $demands = static::getContainer()->get(SetDemandRepository::class);
        $demands->add(self::FOLLOWER_A, $new->id());
        $demands->add(self::FOLLOWER_B, $new->id());
        $demands->add(self::FOLLOWER_A, $old->id());
        $this->loginAsAdmin();

        $this->client->request('GET', '/api/admin/catalog/games/yugioh/sets');

        self::assertResponseStatusCodeSame(200);
        $list = $this->responseList();
        self::assertSame(['NEW', 'ENA', 'OLD'], array_column($list, 'code'));
        self::assertSame([2, 0, 1], array_column($list, 'followers'));
        self::assertSame([
            'id' => $new->id()->toString(),
            'code' => 'NEW',
            'name' => 'New Set',
            'releaseDate' => '2024-01-01',
            'status' => 'listed',
            'enabledByAdmin' => false,
            'followers' => 2,
            'contentSyncedAt' => null,
            'syncError' => null,
        ], $list[0]);
        self::assertIsArray($list[1]);
        self::assertTrue($list[1]['enabledByAdmin']);
    }

    public function test_query_searches_every_set_by_code_or_name_ignoring_case(): void
    {
        $this->addSet('MAMO', 'Magnificent Mavens', '2024-02-02');
        $this->addSet('OLD', 'Unrelated', '2020-01-01');
        $this->loginAsAdmin();

        $this->client->request('GET', '/api/admin/catalog/games/yugioh/sets?q=mam');
        self::assertResponseStatusCodeSame(200);
        self::assertSame(['MAMO'], array_column($this->responseList(), 'code'));

        $this->client->request('GET', '/api/admin/catalog/games/yugioh/sets?q=%20MAV%20');
        self::assertSame(['MAMO'], array_column($this->responseList(), 'code'));

        $this->client->request('GET', '/api/admin/catalog/games/yugioh/sets?q=');
        self::assertResponseStatusCodeSame(200);
        self::assertSame([], $this->responseList());
    }

    public function test_query_gives_at_most_50_sets(): void
    {
        for ($i = 0; $i < 55; ++$i) {
            $this->addSet(\sprintf('S%02d', $i), 'Set '.$i, null);
        }
        $this->loginAsAdmin();

        $this->client->request('GET', '/api/admin/catalog/games/yugioh/sets?q=set');

        self::assertCount(50, $this->responseList());
    }

    public function test_errors(): void
    {
        $this->loginAsAdmin();

        $this->client->request('GET', '/api/admin/catalog/games/nope/sets');
        $this->assertProblem(404, 'not_found');

        $this->client->request('GET', '/api/admin/catalog/games/yugioh/sets?q=a');
        $this->assertProblem(422, 'invalid_query');
        $this->client->request('GET', '/api/admin/catalog/games/yugioh/sets?q=%20a%20');
        $this->assertProblem(422, 'invalid_query');
    }
}

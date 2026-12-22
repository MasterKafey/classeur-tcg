<?php

declare(strict_types=1);

namespace App\Tests\Functional\Catalog;

use App\Catalog\Application\Command\SyncSetList;
use App\Catalog\Domain\GameCode;
use App\Catalog\Domain\Port\SetRepository;
use App\Catalog\Domain\SetStatus;
use App\Shared\Application\AsyncCommandBus;
use App\Tests\Shared\SpyAsyncCommandBus;

final class AdminCatalogTest extends CatalogApiTestCase
{
    private const UNKNOWN = '0197c4e0-5f3a-7b2c-9d1e-8a4b6c2d1e0f';

    public function test_admin_can_force_sync_enable_and_sync_game(): void
    {
        $this->loginAsAdmin();

        $this->postJson('/api/admin/catalog/games/yugioh/sync');
        self::assertResponseStatusCodeSame(202);
        $sets = static::getContainer()->get(SetRepository::class);
        $set = $sets->findByCode(GameCode::fromString('yugioh'), 'DEMO1');
        self::assertNotNull($set);
        $id = $set->id()->toString();

        $this->postJson('/api/admin/catalog/sets/'.$id.'/sync');
        self::assertResponseStatusCodeSame(202);
        $reloaded = $sets->findByCode(GameCode::fromString('yugioh'), 'DEMO1');
        self::assertNotNull($reloaded);
        self::assertNotSame(SetStatus::Listed, $reloaded->status());

        $this->postJson('/api/admin/catalog/sets/'.$id.'/enabled', ['enabled' => true]);
        self::assertResponseStatusCodeSame(204);
    }

    public function test_the_game_synchronisation_only_goes_through_the_queue(): void
    {
        $this->loginAsAdmin();
        $spy = new SpyAsyncCommandBus();
        static::getContainer()->set(AsyncCommandBus::class, $spy);
        $this->client->disableReboot();

        $this->postJson('/api/admin/catalog/games/yugioh/sync');

        self::assertResponseStatusCodeSame(202);
        self::assertEquals([new SyncSetList('yugioh')], $spy->dispatched);
        $sets = static::getContainer()->get(SetRepository::class);
        self::assertNull($sets->findByCode(GameCode::fromString('yugioh'), 'DEMO1'), 'The request itself must not call the source.');
    }

    public function test_admin_errors(): void
    {
        $this->loginAsAdmin();

        $this->postJson('/api/admin/catalog/games/nope/sync');
        $this->assertProblem(404, 'not_found');
        $this->postJson('/api/admin/catalog/sets/'.self::UNKNOWN.'/sync');
        $this->assertProblem(404, 'not_found');
        $this->postJson('/api/admin/catalog/sets/not-a-uuid/sync');
        $this->assertProblem(404, 'not_found');
        $this->postJson('/api/admin/catalog/sets/'.self::UNKNOWN.'/enabled', ['enabled' => true]);
        $this->assertProblem(404, 'not_found');
        $this->postJson('/api/admin/catalog/sets/'.self::UNKNOWN.'/enabled', ['enabled' => 'yes']);
        $this->assertProblem(422, 'validation_failed');
        $this->postJson('/api/admin/catalog/sets/'.self::UNKNOWN.'/enabled');
        $this->assertProblem(422, 'validation_failed');
    }

    public function test_non_admin_gets_403_on_admin_catalog(): void
    {
        $this->postJson('/api/admin/catalog/games/yugioh/sync');
        $this->assertProblem(401, 'unauthenticated');

        $this->loginAsMember();
        foreach (['/api/admin/catalog/games/yugioh/sync', '/api/admin/catalog/sets/'.self::UNKNOWN.'/sync'] as $uri) {
            $this->postJson($uri);
            $this->assertProblem(403, 'forbidden');
        }
        $this->postJson('/api/admin/catalog/sets/'.self::UNKNOWN.'/enabled', ['enabled' => true]);
        $this->assertProblem(403, 'forbidden');
    }
}

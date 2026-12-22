<?php

declare(strict_types=1);

namespace App\Tests\Functional\Catalog;

use App\Catalog\Application\Command\ForceSetSync;
use App\Catalog\Application\Command\SyncSetList;
use App\Catalog\Domain\GameCode;
use App\Catalog\Domain\Port\SetRepository;
use App\Shared\Application\CommandBus;
use App\Tests\Functional\ApiTestCase;

abstract class CatalogApiTestCase extends ApiTestCase
{
    /**
     * Lists the sets of the fixture source and loads the content of DEMO1 (queued commands run inline in tests).
     */
    protected function loadDemoSets(): string
    {
        $bus = static::getContainer()->get(CommandBus::class);
        $bus->dispatch(new SyncSetList('yugioh'));
        $set = static::getContainer()->get(SetRepository::class)->findByCode(GameCode::fromString('yugioh'), 'DEMO1');
        self::assertNotNull($set);
        $bus->dispatch(new ForceSetSync($set->id()->toString()));

        return $set->id()->toString();
    }

    protected function loginAsMember(): void
    {
        $this->registerAndConfirm('jean@exemple.fr');
        $this->login('jean@exemple.fr');
    }

    protected function loginAsAdmin(): void
    {
        $this->registerConfirmAndPromote('admin@exemple.fr');
        $this->login('admin@exemple.fr');
    }

    /**
     * @return list<mixed>
     */
    protected function responseList(): array
    {
        $data = json_decode((string) $this->client->getResponse()->getContent(), true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($data);

        return array_values($data);
    }
}

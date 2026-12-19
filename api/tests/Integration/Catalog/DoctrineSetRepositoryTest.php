<?php

declare(strict_types=1);

namespace App\Tests\Integration\Catalog;

use App\Catalog\Domain\GameCode;
use App\Catalog\Domain\Port\SetDemandRepository;
use App\Catalog\Domain\Port\SetRepository;
use App\Catalog\Domain\Set;
use App\Catalog\Domain\SetId;
use App\Catalog\Domain\SetStatus;
use App\Tests\Contract\Catalog\SetRepositoryContract;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class DoctrineSetRepositoryTest extends KernelTestCase
{
    use SetRepositoryContract;

    protected function setRepository(): SetRepository
    {
        return self::getContainer()->get(SetRepository::class);
    }

    protected function demandRepository(): SetDemandRepository
    {
        return self::getContainer()->get(SetDemandRepository::class);
    }

    protected function forgetLoadedSets(): void
    {
        self::getContainer()->get('doctrine')->getManager()->clear();
    }

    public function test_a_later_save_does_not_write_queued_over_a_status_changed_behind_the_entity_manager(): void
    {
        $repository = $this->setRepository();
        $set = Set::list(SetId::generate(), GameCode::fromString('yugioh'), 'MAMO', 'Magnificent Mavens', null, 10, 'Magnificent Mavens', new \DateTimeImmutable('2026-01-01 00:00:00+00:00'));
        $repository->save($set);
        $loaded = $repository->get($set->id());

        self::assertTrue($repository->transitionToQueued($set->id(), false, new \DateTimeImmutable('2026-03-01 08:00:00+00:00')));

        // A worker moves the row on while this entity manager still holds the set.
        $connection = self::getContainer()->get('doctrine')->getConnection();
        self::assertInstanceOf(Connection::class, $connection);
        $connection->executeStatement(
            'UPDATE catalog_set SET status = :status WHERE id = :id',
            ['status' => 'syncing', 'id' => $set->id()->toString()],
        );

        $loaded->updateListing('Renamed', null, 12, 'Renamed');
        $repository->save($loaded);
        $this->forgetLoadedSets();

        $reloaded = $repository->get($set->id());
        self::assertSame(SetStatus::Syncing, $reloaded->status());
        self::assertSame('Renamed', $reloaded->name());
    }
}

<?php

declare(strict_types=1);

namespace App\Tests\Integration\Catalog;

use App\Catalog\Application\Command\SyncSetContent;
use App\Catalog\Application\Command\SyncSetContentHandler;
use App\Catalog\Domain\Finish;
use App\Catalog\Domain\GameCode;
use App\Catalog\Domain\Port\CardRepository;
use App\Catalog\Domain\Port\RarityRepository;
use App\Catalog\Domain\Port\SetRepository;
use App\Catalog\Domain\Port\SourceCard;
use App\Catalog\Domain\Port\SourcePrinting;
use App\Catalog\Domain\RarityCode;
use App\Catalog\Domain\Set;
use App\Catalog\Domain\SetId;
use App\Catalog\Infrastructure\Game\TaggedGameRegistry;
use App\Shared\Application\TransactionalSession;
use App\Shared\Domain\Clock;
use App\Tests\Catalog\FakeCatalogSource;
use App\Tests\Catalog\FakeGameModule;
use App\Tests\Catalog\SpyCatalogLogger;
use App\Tests\Catalog\SpyPrintingHoldings;
use App\Tests\Catalog\SpyQuickEntryContents;
use App\Tests\Shared\SpyAsyncCommandBus;
use App\Tests\Shared\SpyEventPublisher;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\DriverException;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * A real database error in the middle of the merge: the set must end failed, not syncing.
 */
final class SyncSetContentCrashTest extends KernelTestCase
{
    public function test_a_database_error_during_the_merge_leaves_the_set_failed(): void
    {
        $container = self::getContainer();
        $sets = $container->get(SetRepository::class);
        $set = Set::list(SetId::generate(), GameCode::fromString('yugioh'), 'CRASH', 'Crash set', null, 1, 'Crash set', new \DateTimeImmutable('2026-01-01 00:00:00+00:00'));
        $set->markQueued(new \DateTimeImmutable('2026-01-01 00:00:00+00:00'));
        $sets->save($set);

        $source = new FakeCatalogSource();
        // catalog_card.cardmarket_id is an INT (4 bytes): the insert fails inside the merge transaction. (Not the number
        // or the source id: a card whose bounded column cannot be stored is skipped before the merge.)
        $source->cards['Crash set'] = [
            new SourceCard('1', '001', ['en' => 'Out of range'], [], [new SourcePrinting(RarityCode::fromString('R'), Finish::Normal)], 3_000_000_000),
        ];
        $logger = new SpyCatalogLogger();
        $handler = new SyncSetContentHandler(
            new TaggedGameRegistry([new FakeGameModule(source: $source)]),
            $sets,
            $container->get(CardRepository::class),
            $container->get(RarityRepository::class),
            $container->get(TransactionalSession::class),
            new SpyAsyncCommandBus(),
            $container->get(Clock::class),
            $logger,
            new SpyEventPublisher(),
            new SpyQuickEntryContents(),
            new SpyPrintingHoldings(),
        );

        try {
            $handler(new SyncSetContent($set->id()->toString()));
            self::fail('expected the database error to be rethrown');
        } catch (DriverException) {
        }

        $connection = $container->get('doctrine')->getConnection();
        self::assertInstanceOf(Connection::class, $connection);
        self::assertSame(
            ['status' => 'failed', 'sync_error' => 'source_unavailable'],
            $connection->fetchAssociative('SELECT status, sync_error FROM catalog_set WHERE id = :id', ['id' => $set->id()->toString()]),
        );
        self::assertSame('error', $logger->entries[0]['level']);

        // The entity manager closed by the failure has been reset: the repositories work again.
        $container->get('doctrine')->getManager()->clear();
        self::assertSame('failed', $sets->get($set->id())->status()->value);
    }
}

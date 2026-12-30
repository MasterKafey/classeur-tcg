<?php

declare(strict_types=1);

namespace App\Tests\Unit\Catalog\Application;

use App\Catalog\Application\Command\DownloadPrintingImages;
use App\Catalog\Application\Command\DownloadSetImages;
use App\Catalog\Application\Command\SyncSetContentHandler;
use App\Catalog\Application\Command\SyncSetNow;
use App\Catalog\Application\Command\SyncSetNowHandler;
use App\Catalog\Domain\Exception\SetNotFound;
use App\Catalog\Domain\Finish;
use App\Catalog\Domain\GameCode;
use App\Catalog\Domain\Port\SourceCard;
use App\Catalog\Domain\Port\SourcePrinting;
use App\Catalog\Domain\RarityCode;
use App\Catalog\Domain\Set;
use App\Catalog\Domain\SetId;
use App\Catalog\Domain\SetStatus;
use App\Catalog\Infrastructure\Game\TaggedGameRegistry;
use App\Catalog\Infrastructure\Game\YuGiOh\YuGiOhRules;
use App\Tests\Catalog\DetachedCardRepository;
use App\Tests\Catalog\DetachedSetRepository;
use App\Tests\Catalog\FakeCatalogSource;
use App\Tests\Catalog\FakeGameModule;
use App\Tests\Catalog\InMemory\InMemoryRarityRepository;
use App\Tests\Catalog\SpyCatalogLogger;
use App\Tests\Catalog\SpyPrintingHoldings;
use App\Tests\Catalog\SpyQuickEntryContents;
use App\Tests\Shared\FrozenClock;
use App\Tests\Shared\ImmediateTransactionalSession;
use App\Tests\Shared\SpyAsyncCommandBus;
use App\Tests\Shared\SpyEventPublisher;
use PHPUnit\Framework\TestCase;

final class SyncSetNowHandlerTest extends TestCase
{
    private DetachedSetRepository $sets;
    private DetachedCardRepository $cards;
    private FakeCatalogSource $source;
    private SpyAsyncCommandBus $bus;
    private SyncSetNowHandler $handler;

    protected function setUp(): void
    {
        $this->sets = new DetachedSetRepository();
        $this->cards = new DetachedCardRepository();
        $this->source = new FakeCatalogSource();
        $this->bus = new SpyAsyncCommandBus();
        $clock = new FrozenClock('2026-12-19 10:00:00+00:00');
        $content = new SyncSetContentHandler(
            new TaggedGameRegistry([new FakeGameModule(rules: new YuGiOhRules(), source: $this->source)]),
            $this->sets,
            $this->cards,
            new InMemoryRarityRepository(),
            new ImmediateTransactionalSession(),
            $this->bus,
            $clock,
            new SpyCatalogLogger(),
            new SpyEventPublisher(),
            new SpyQuickEntryContents(),
            new SpyPrintingHoldings(),
        );
        $this->handler = new SyncSetNowHandler($this->sets, $clock, $content);
    }

    public function test_a_listed_set_is_ready_at_the_end_of_the_call(): void
    {
        $set = $this->listedSet();
        $this->source->cards['Magnificent Mavens'] = [
            new SourceCard('1', '001', ['en' => 'Card one'], [], [new SourcePrinting(RarityCode::fromString('R'), Finish::Normal, 'Rare')]),
            new SourceCard('2', '002', ['en' => 'Card two'], [], []),
        ];

        ($this->handler)(new SyncSetNow($set->id()->toString()));

        self::assertSame(SetStatus::Ready, $this->sets->get($set->id())->status());
        self::assertCount(2, $this->cards->ofSet($set->id()));
        // Only the images are left to the worker: the content itself never goes through the async bus.
        self::assertEquals([new DownloadSetImages($set->id()->toString()), new DownloadPrintingImages($set->id()->toString())], $this->bus->dispatched);
    }

    public function test_a_ready_set_is_synchronised_again(): void
    {
        $set = $this->listedSet(static function (Set $set): void {
            $set->markSyncing(new \DateTimeImmutable('2026-01-01 00:00:00+00:00'));
            $set->markReady(new \DateTimeImmutable('2026-01-01 00:00:00+00:00'));
        });
        $this->source->cards['Magnificent Mavens'] = [new SourceCard('1', '001', ['en' => 'Card one'], [], [])];

        ($this->handler)(new SyncSetNow($set->id()->toString()));

        $stored = $this->sets->get($set->id());
        self::assertSame(SetStatus::Ready, $stored->status());
        self::assertEquals(new \DateTimeImmutable('2026-12-19 10:00:00+00:00'), $stored->contentSyncedAt());
    }

    public function test_an_unknown_or_malformed_set_is_refused(): void
    {
        try {
            ($this->handler)(new SyncSetNow(SetId::generate()->toString()));
            self::fail('expected SetNotFound');
        } catch (SetNotFound) {
        }

        $this->expectException(SetNotFound::class);
        ($this->handler)(new SyncSetNow('nope'));
    }

    public function test_a_set_that_cannot_be_queued_is_reported_as_not_found(): void
    {
        $set = $this->listedSet();
        $this->sets->refuseTransitions = true;

        try {
            ($this->handler)(new SyncSetNow($set->id()->toString()));
            self::fail('expected SetNotFound');
        } catch (SetNotFound) {
        }

        self::assertSame(SetStatus::Listed, $this->sets->get($set->id())->status());
        self::assertSame([], $this->bus->dispatched);
    }

    /** @param (callable(Set): mixed)|null $prepare */
    private function listedSet(?callable $prepare = null): Set
    {
        $set = Set::list(SetId::generate(), GameCode::fromString('yugioh'), 'MAMO', 'Magnificent Mavens', null, 2, 'Magnificent Mavens', new \DateTimeImmutable('2026-01-01 00:00:00+00:00'));
        if (null !== $prepare) {
            $prepare($set);
        }
        $this->sets->seed($set);

        return $set;
    }
}

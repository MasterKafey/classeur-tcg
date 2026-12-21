<?php

declare(strict_types=1);

namespace App\Tests\Unit\Catalog\Application;

use App\Catalog\Application\Command\ForceSetSync;
use App\Catalog\Application\Command\ForceSetSyncHandler;
use App\Catalog\Application\Command\SyncSetContent;
use App\Catalog\Domain\Exception\SetNotFound;
use App\Catalog\Domain\GameCode;
use App\Catalog\Domain\Set;
use App\Catalog\Domain\SetId;
use App\Catalog\Domain\SetStatus;
use App\Catalog\Domain\SyncError;
use App\Tests\Catalog\DetachedSetRepository;
use App\Tests\Shared\FrozenClock;
use App\Tests\Shared\SpyAsyncCommandBus;
use PHPUnit\Framework\TestCase;

final class ForceSetSyncHandlerTest extends TestCase
{
    private DetachedSetRepository $sets;
    private SpyAsyncCommandBus $bus;
    private ForceSetSyncHandler $handler;

    protected function setUp(): void
    {
        $this->sets = new DetachedSetRepository();
        $this->bus = new SpyAsyncCommandBus();
        $this->handler = new ForceSetSyncHandler($this->sets, $this->bus, new FrozenClock('2026-12-19 10:00:00+00:00'));
    }

    public function test_force_sync_requeues_a_ready_set(): void
    {
        $set = $this->set(static function (Set $set): void {
            $set->markSyncing(new \DateTimeImmutable('2026-01-01 00:00:00+00:00'));
            $set->markReady(new \DateTimeImmutable('2026-01-01'));
        });

        ($this->handler)(new ForceSetSync($set->id()->toString()));

        self::assertSame(SetStatus::Queued, $this->sets->get($set->id())->status());
        self::assertEquals([new SyncSetContent($set->id()->toString())], $this->bus->dispatched);
    }

    public function test_force_sync_retries_a_set_whose_source_was_empty_a_minute_ago(): void
    {
        $set = $this->set(static function (Set $set): void {
            $set->markSyncing(new \DateTimeImmutable('2026-12-19 09:58:00+00:00'));
            $set->markFailed(SyncError::SourceEmpty, new \DateTimeImmutable('2026-12-19 09:59:00+00:00'));
        });

        ($this->handler)(new ForceSetSync($set->id()->toString()));

        self::assertSame(SetStatus::Queued, $this->sets->get($set->id())->status());
        self::assertEquals([new SyncSetContent($set->id()->toString())], $this->bus->dispatched);
    }

    public function test_force_sync_queues_a_listed_set(): void
    {
        $set = $this->set();

        ($this->handler)(new ForceSetSync($set->id()->toString()));

        self::assertSame(SetStatus::Queued, $this->sets->get($set->id())->status());
        self::assertCount(1, $this->bus->dispatched);
    }

    public function test_a_set_stuck_in_queued_or_syncing_is_queued_again(): void
    {
        $queued = $this->set(static fn (Set $set) => $set->markQueued(new \DateTimeImmutable('2026-01-01 00:00:00+00:00')));
        $syncing = $this->set(static fn (Set $set) => $set->markSyncing(new \DateTimeImmutable('2026-01-01 00:00:00+00:00')));

        ($this->handler)(new ForceSetSync($queued->id()->toString()));
        ($this->handler)(new ForceSetSync($syncing->id()->toString()));

        self::assertEquals([
            new SyncSetContent($queued->id()->toString()),
            new SyncSetContent($syncing->id()->toString()),
        ], $this->bus->dispatched);
        foreach ([$queued, $syncing] as $set) {
            self::assertSame(SetStatus::Queued, $this->sets->get($set->id())->status());
            self::assertEquals(new \DateTimeImmutable('2026-12-19 10:00:00+00:00'), $this->sets->get($set->id())->statusChangedAt());
        }
    }

    public function test_unknown_or_malformed_set_is_refused(): void
    {
        try {
            ($this->handler)(new ForceSetSync(SetId::generate()->toString()));
            self::fail('expected SetNotFound');
        } catch (SetNotFound) {
        }
        self::assertSame([], $this->bus->dispatched);

        $this->expectException(SetNotFound::class);
        ($this->handler)(new ForceSetSync('nope'));
    }

    /** @param (callable(Set): mixed)|null $prepare */
    private function set(?callable $prepare = null): Set
    {
        $set = Set::list(SetId::generate(), GameCode::fromString('yugioh'), 'MAMO', 'Magnificent Mavens', null, 100, 'Magnificent Mavens', new \DateTimeImmutable('2026-01-01 00:00:00+00:00'));
        if (null !== $prepare) {
            $prepare($set);
        }
        $this->sets->seed($set);

        return $set;
    }
}

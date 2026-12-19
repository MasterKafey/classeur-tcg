<?php

declare(strict_types=1);

namespace App\Tests\Unit\Catalog\Application;

use App\Catalog\Application\Command\RefreshTrackedSets;
use App\Catalog\Application\Command\RefreshTrackedSetsHandler;
use App\Catalog\Application\Command\SyncSetContent;
use App\Catalog\Domain\GameCode;
use App\Catalog\Domain\Set;
use App\Catalog\Domain\SetId;
use App\Catalog\Domain\SetStatus;
use App\Catalog\Domain\SyncError;
use App\Tests\Catalog\DetachedSetRepository;
use App\Tests\Catalog\InMemory\InMemorySetDemandRepository;
use App\Tests\Catalog\InMemory\InMemorySetDemandStore;
use App\Tests\Shared\FrozenClock;
use App\Tests\Shared\SpyAsyncCommandBus;
use PHPUnit\Framework\TestCase;

final class RefreshTrackedSetsHandlerTest extends TestCase
{
    private const USER = '0190a000-0000-7000-8000-000000000001';

    private DetachedSetRepository $sets;
    private InMemorySetDemandRepository $demands;
    private SpyAsyncCommandBus $bus;
    private RefreshTrackedSetsHandler $handler;

    protected function setUp(): void
    {
        $store = new InMemorySetDemandStore();
        $this->sets = new DetachedSetRepository($store);
        $this->demands = new InMemorySetDemandRepository($store);
        $this->bus = new SpyAsyncCommandBus();
        $this->handler = new RefreshTrackedSetsHandler($this->sets, $this->bus, new FrozenClock('2026-12-19 04:30:00'));
    }

    public function test_refresh_tracked_sets_requeues_failed_and_stale_tracked_only(): void
    {
        $failed = $this->set('AFAIL', static fn (Set $s) => self::failed($s), demand: true);
        $stale = $this->set('BSTALE', static fn (Set $s) => self::ready($s, '2026-12-11 04:29:59'), admin: true);
        $this->set('CFRESH', static fn (Set $s) => self::ready($s, '2026-12-13 00:00:00'), demand: true);
        $this->set('DLIMIT', static fn (Set $s) => self::ready($s, '2026-12-12 04:30:00'), demand: true);
        $this->set('EUNTRACKEDFAIL', static fn (Set $s) => self::failed($s));
        $this->set('FUNTRACKEDOLD', static fn (Set $s) => self::ready($s, '2025-01-01'));
        $this->set('GSYNCING', static fn (Set $s) => $s->markSyncing(), demand: true);
        $this->set('HLISTED', null, demand: true);

        ($this->handler)(new RefreshTrackedSets());

        self::assertEquals([
            new SyncSetContent($failed->id()->toString()),
            new SyncSetContent($stale->id()->toString()),
        ], $this->bus->dispatched);
        self::assertSame(SetStatus::Queued, $this->sets->get($failed->id())->status());
        self::assertSame(SetStatus::Queued, $this->sets->get($stale->id())->status());
    }

    public function test_nothing_to_refresh_queues_nothing(): void
    {
        ($this->handler)(new RefreshTrackedSets());

        self::assertSame([], $this->bus->dispatched);
    }

    /** @param (callable(Set): mixed)|null $prepare */
    private function set(string $code, ?callable $prepare, bool $demand = false, bool $admin = false): Set
    {
        $set = Set::list(SetId::generate(), GameCode::fromString('yugioh'), $code, $code, null, 10, $code);
        if (null !== $prepare) {
            $prepare($set);
        }
        $set->enable($admin);
        $this->sets->seed($set);
        if ($demand) {
            $this->demands->add(self::USER, $set->id());
        }

        return $set;
    }

    private static function failed(Set $set): void
    {
        $set->markSyncing();
        $set->markFailed(SyncError::SourceUnavailable);
    }

    private static function ready(Set $set, string $at): void
    {
        $set->markSyncing();
        $set->markReady(new \DateTimeImmutable($at));
    }
}

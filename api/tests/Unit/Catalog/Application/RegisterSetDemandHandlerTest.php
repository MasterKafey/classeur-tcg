<?php

declare(strict_types=1);

namespace App\Tests\Unit\Catalog\Application;

use App\Catalog\Application\Command\RegisterSetDemand;
use App\Catalog\Application\Command\RegisterSetDemandHandler;
use App\Catalog\Application\Command\SyncSetContent;
use App\Catalog\Domain\Exception\SetNotFound;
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

final class RegisterSetDemandHandlerTest extends TestCase
{
    private const ALICE = '0190a000-0000-7000-8000-000000000001';
    private const BOB = '0190a000-0000-7000-8000-000000000002';

    private DetachedSetRepository $sets;
    private InMemorySetDemandRepository $demands;
    private SpyAsyncCommandBus $bus;
    private RegisterSetDemandHandler $handler;

    protected function setUp(): void
    {
        $store = new InMemorySetDemandStore();
        $this->sets = new DetachedSetRepository($store);
        $this->demands = new InMemorySetDemandRepository($store);
        $this->bus = new SpyAsyncCommandBus();
        $this->handler = new RegisterSetDemandHandler($this->sets, $this->demands, $this->bus, new FrozenClock('2026-12-19 10:00:00+00:00'));
    }

    public function test_register_demand_on_listed_set_queues_one_sync(): void
    {
        $set = $this->set();

        ($this->handler)(new RegisterSetDemand(self::ALICE, $set->id()->toString()));
        ($this->handler)(new RegisterSetDemand(self::BOB, $set->id()->toString()));

        self::assertEquals([new SyncSetContent($set->id()->toString())], $this->bus->dispatched);
        self::assertSame(SetStatus::Queued, $this->sets->get($set->id())->status());
        self::assertEquals(new \DateTimeImmutable('2026-12-19 10:00:00+00:00'), $this->sets->get($set->id())->statusChangedAt());
        self::assertSame([], $this->sets->saved, 'the status moves through the atomic transition only');

        $this->demands->remove(self::ALICE, $set->id());
        self::assertTrue($this->demands->hasDemand($set->id()), 'both demand rows are present');
        $this->demands->remove(self::BOB, $set->id());
        self::assertFalse($this->demands->hasDemand($set->id()));
    }

    public function test_register_demand_on_failed_set_queues_a_sync(): void
    {
        $set = $this->set(static function (Set $set): void {
            $set->markSyncing(new \DateTimeImmutable('2026-01-01 00:00:00+00:00'));
            $set->markFailed(SyncError::SourceUnavailable, new \DateTimeImmutable('2026-01-01 00:00:00+00:00'));
        });

        ($this->handler)(new RegisterSetDemand(self::ALICE, $set->id()->toString()));

        self::assertEquals([new SyncSetContent($set->id()->toString())], $this->bus->dispatched);
        self::assertSame(SetStatus::Queued, $this->sets->get($set->id())->status());
    }

    public function test_register_demand_on_ready_set_queues_nothing(): void
    {
        $set = $this->set(static function (Set $set): void {
            $set->markSyncing(new \DateTimeImmutable('2026-01-01 00:00:00+00:00'));
            $set->markReady(new \DateTimeImmutable('2026-01-01'));
        });

        ($this->handler)(new RegisterSetDemand(self::ALICE, $set->id()->toString()));

        self::assertSame([], $this->bus->dispatched);
        self::assertSame(SetStatus::Ready, $this->sets->get($set->id())->status());
        self::assertTrue($this->demands->hasDemand($set->id()));
    }

    public function test_register_demand_on_syncing_set_queues_nothing(): void
    {
        $set = $this->set(static fn (Set $set) => $set->markSyncing(new \DateTimeImmutable('2026-01-01 00:00:00+00:00')));

        ($this->handler)(new RegisterSetDemand(self::ALICE, $set->id()->toString()));

        self::assertSame([], $this->bus->dispatched);
        self::assertSame(SetStatus::Syncing, $this->sets->get($set->id())->status());
        self::assertTrue($this->demands->hasDemand($set->id()));
    }

    public function test_the_same_user_twice_is_idempotent(): void
    {
        $set = $this->set();

        ($this->handler)(new RegisterSetDemand(self::ALICE, $set->id()->toString()));
        ($this->handler)(new RegisterSetDemand(self::ALICE, $set->id()->toString()));

        self::assertCount(1, $this->bus->dispatched);
        $this->demands->remove(self::ALICE, $set->id());
        self::assertFalse($this->demands->hasDemand($set->id()));
    }

    public function test_unknown_set_is_refused_without_demand(): void
    {
        $id = SetId::generate();

        try {
            ($this->handler)(new RegisterSetDemand(self::ALICE, $id->toString()));
            self::fail('expected SetNotFound');
        } catch (SetNotFound) {
        }

        self::assertFalse($this->demands->hasDemand($id));
        self::assertSame([], $this->bus->dispatched);
    }

    public function test_malformed_set_id_is_an_unknown_set(): void
    {
        $this->expectException(SetNotFound::class);

        ($this->handler)(new RegisterSetDemand(self::ALICE, 'not-a-uuid'));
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

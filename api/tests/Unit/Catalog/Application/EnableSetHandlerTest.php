<?php

declare(strict_types=1);

namespace App\Tests\Unit\Catalog\Application;

use App\Catalog\Application\Command\EnableSet;
use App\Catalog\Application\Command\EnableSetHandler;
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

final class EnableSetHandlerTest extends TestCase
{
    private DetachedSetRepository $sets;
    private SpyAsyncCommandBus $bus;
    private EnableSetHandler $handler;

    protected function setUp(): void
    {
        $this->sets = new DetachedSetRepository();
        $this->bus = new SpyAsyncCommandBus();
        $this->handler = new EnableSetHandler($this->sets, $this->bus, new FrozenClock('2026-12-19 10:00:00+00:00'));
    }

    public function test_enable_set_makes_it_tracked_and_queues_if_not_loaded(): void
    {
        $set = $this->set();

        ($this->handler)(new EnableSet($set->id()->toString(), true));

        $stored = $this->sets->get($set->id());
        self::assertTrue($stored->enabledByAdmin());
        self::assertSame(SetStatus::Queued, $stored->status());
        self::assertEquals(new \DateTimeImmutable('2026-12-19 10:00:00+00:00'), $stored->statusChangedAt());
        self::assertEquals([new SyncSetContent($set->id()->toString())], $this->bus->dispatched);
        self::assertCount(1, $this->sets->saved, 'the flag is saved before the status moves');
        self::assertSame(SetStatus::Listed, $this->sets->saved[0]->status());
    }

    public function test_enable_a_failed_set_queues_it_again(): void
    {
        $set = $this->set(static function (Set $set): void {
            $set->markSyncing(new \DateTimeImmutable('2026-01-01 00:00:00+00:00'));
            $set->markFailed(SyncError::SourceEmpty, new \DateTimeImmutable('2026-01-01 00:00:00+00:00'));
        });

        ($this->handler)(new EnableSet($set->id()->toString(), true));

        self::assertSame(SetStatus::Queued, $this->sets->get($set->id())->status());
        self::assertCount(1, $this->bus->dispatched);
    }

    public function test_enable_a_ready_set_queues_nothing(): void
    {
        $set = $this->set(static function (Set $set): void {
            $set->markSyncing(new \DateTimeImmutable('2026-01-01 00:00:00+00:00'));
            $set->markReady(new \DateTimeImmutable('2026-01-01'));
        });

        ($this->handler)(new EnableSet($set->id()->toString(), true));

        $stored = $this->sets->get($set->id());
        self::assertTrue($stored->enabledByAdmin());
        self::assertSame(SetStatus::Ready, $stored->status());
        self::assertSame([], $this->bus->dispatched);
    }

    public function test_disable_only_disables(): void
    {
        $set = $this->set(static fn (Set $set) => $set->enable(true));

        ($this->handler)(new EnableSet($set->id()->toString(), false));

        $stored = $this->sets->get($set->id());
        self::assertFalse($stored->enabledByAdmin());
        self::assertSame(SetStatus::Listed, $stored->status());
        self::assertSame([], $this->bus->dispatched);
    }

    public function test_unknown_or_malformed_set_is_refused(): void
    {
        try {
            ($this->handler)(new EnableSet(SetId::generate()->toString(), true));
            self::fail('expected SetNotFound');
        } catch (SetNotFound) {
        }

        $this->expectException(SetNotFound::class);
        ($this->handler)(new EnableSet('nope', true));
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

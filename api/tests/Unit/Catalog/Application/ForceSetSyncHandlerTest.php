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
use App\Tests\Catalog\DetachedSetRepository;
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
        $this->handler = new ForceSetSyncHandler($this->sets, $this->bus);
    }

    public function test_force_sync_requeues_a_ready_set(): void
    {
        $set = $this->set(static function (Set $set): void {
            $set->markSyncing();
            $set->markReady(new \DateTimeImmutable('2026-01-01'));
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

    public function test_a_set_already_queued_or_syncing_is_left_alone(): void
    {
        $queued = $this->set(static fn (Set $set) => $set->markQueued());
        $syncing = $this->set(static fn (Set $set) => $set->markSyncing());

        ($this->handler)(new ForceSetSync($queued->id()->toString()));
        ($this->handler)(new ForceSetSync($syncing->id()->toString()));

        self::assertSame([], $this->bus->dispatched);
        self::assertSame(SetStatus::Syncing, $this->sets->get($syncing->id())->status());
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
        $set = Set::list(SetId::generate(), GameCode::fromString('yugioh'), 'MAMO', 'Magnificent Mavens', null, 100, 'Magnificent Mavens');
        if (null !== $prepare) {
            $prepare($set);
        }
        $this->sets->seed($set);

        return $set;
    }
}

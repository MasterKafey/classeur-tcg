<?php

declare(strict_types=1);

namespace App\Tests\Contract\Catalog;

use App\Catalog\Domain\Exception\SetNotFound;
use App\Catalog\Domain\GameCode;
use App\Catalog\Domain\Port\SetDemandRepository;
use App\Catalog\Domain\Port\SetRepository;
use App\Catalog\Domain\Set;
use App\Catalog\Domain\SetId;
use App\Catalog\Domain\SetStatus;
use App\Catalog\Domain\SyncError;

/**
 * Behaviour every SetRepository implementation must honour (in-memory and Doctrine alike).
 */
trait SetRepositoryContract
{
    abstract protected function setRepository(): SetRepository;

    /**
     * Shares its storage with the set repository: a demand makes a set tracked.
     */
    abstract protected function demandRepository(): SetDemandRepository;

    /**
     * Forgets what the repository may hold in memory, so that the next read really goes to the storage.
     */
    protected function forgetLoadedSets(): void
    {
    }

    private function newSet(string $code, string $name, ?string $releaseDate = null, string $game = 'yugioh'): Set
    {
        return Set::list(
            SetId::generate(),
            GameCode::fromString($game),
            $code,
            $name,
            null === $releaseDate ? null : new \DateTimeImmutable($releaseDate),
            10,
            $name,
        );
    }

    private function saved(string $code, string $name, ?string $releaseDate = null): Set
    {
        $set = $this->newSet($code, $name, $releaseDate);
        $this->setRepository()->save($set);

        return $set;
    }

    /**
     * @param list<Set> $sets
     *
     * @return list<string>
     */
    private function codes(array $sets): array
    {
        return array_map(static fn (Set $set): string => $set->code(), $sets);
    }

    public function test_save_then_get_round_trips_every_field(): void
    {
        $set = $this->newSet('MAMO', 'Magnificent Mavens', '2024-02-02');
        $set->enable(true);
        $this->setRepository()->save($set);
        $this->forgetLoadedSets();

        $loaded = $this->setRepository()->get($set->id());

        self::assertTrue($set->id()->equals($loaded->id()));
        self::assertTrue($loaded->game()->equals(GameCode::fromString('yugioh')));
        self::assertSame('MAMO', $loaded->code());
        self::assertSame('Magnificent Mavens', $loaded->name());
        self::assertSame('2024-02-02', $loaded->releaseDate()?->format('Y-m-d'));
        self::assertSame(10, $loaded->declaredCardCount());
        self::assertSame('Magnificent Mavens', $loaded->sourceRef());
        self::assertSame(SetStatus::Listed, $loaded->status());
        self::assertNull($loaded->contentSyncedAt());
        self::assertNull($loaded->syncError());
        self::assertTrue($loaded->enabledByAdmin());
    }

    public function test_sync_outcome_is_persisted(): void
    {
        $repository = $this->setRepository();
        $set = $this->saved('MAMO', 'Magnificent Mavens');
        $set->markQueued();
        $set->markSyncing();
        $set->markFailed(SyncError::SourceUnavailable);
        $repository->save($set);
        $this->forgetLoadedSets();

        $failed = $repository->get($set->id());
        self::assertSame(SetStatus::Failed, $failed->status());
        self::assertSame(SyncError::SourceUnavailable, $failed->syncError());

        $failed->markSyncing();
        $failed->markReady(new \DateTimeImmutable('2026-03-01 10:00:00+00:00'));
        $repository->save($failed);
        $this->forgetLoadedSets();

        $ready = $repository->get($set->id());
        self::assertSame(SetStatus::Ready, $ready->status());
        self::assertNull($ready->syncError());
        self::assertEquals(new \DateTimeImmutable('2026-03-01 10:00:00+00:00'), $ready->contentSyncedAt());
    }

    public function test_get_unknown_set_fails(): void
    {
        $this->expectException(SetNotFound::class);
        $this->setRepository()->get(SetId::generate());
    }

    public function test_find_by_code_is_scoped_to_the_game(): void
    {
        $repository = $this->setRepository();
        $set = $this->saved('MAMO', 'Magnificent Mavens');

        $found = $repository->findByCode(GameCode::fromString('yugioh'), 'MAMO');
        self::assertNotNull($found);
        self::assertTrue($set->id()->equals($found->id()));
        self::assertNull($repository->findByCode(GameCode::fromString('yugioh'), 'NOPE'));
        self::assertNull($repository->findByCode(GameCode::fromString('magic'), 'MAMO'));
    }

    public function test_search_ranks_exact_code_then_name_prefix_then_contains_then_by_date(): void
    {
        $repository = $this->setRepository();
        $this->saved('ZZZ1', 'Maze of Memories', '2020-01-01');       // name prefix, older
        $this->saved('ZZZ2', 'Mazes Again', '2023-01-01');            // name prefix, newer
        $this->saved('ZZZ3', 'The Maze Returns', '2021-01-01');       // name contains
        $this->saved('MAZ', 'Another Thing', '2019-01-01');           // code prefix only
        $this->saved('MAZE', 'Whatever', '2018-01-01');               // exact code
        $this->saved('QQQ1', 'Unrelated', '2024-01-01');
        $this->saved('ZZZ4', 'M-a.z e Dotted', null);                 // normalized prefix, no date
        $this->forgetLoadedSets();

        $found = $repository->search(GameCode::fromString('yugioh'), 'maze', 25);

        // 1) code equals, 2) normalized name starts with (newest first, undated last), 3) contains or code starts with.
        self::assertSame(['MAZE', 'ZZZ2', 'ZZZ1', 'ZZZ4', 'ZZZ3'], $this->codes($found));

        $withCodePrefix = $repository->search(GameCode::fromString('yugioh'), 'MAZ', 25);
        self::assertSame(['MAZ', 'ZZZ2', 'ZZZ1', 'ZZZ4', 'ZZZ3', 'MAZE'], $this->codes($withCodePrefix));
    }

    public function test_search_ignores_punctuation_and_case_and_respects_the_limit(): void
    {
        $repository = $this->setRepository();
        $this->saved('LOB', 'Legend of Blue-Eyes', '2002-03-08');
        $this->saved('LDK2', 'Legendary Decks II', '2013-01-01');

        $found = $repository->search(GameCode::fromString('yugioh'), 'LEGEND  of', 25);
        self::assertSame(['LOB'], $this->codes($found));

        self::assertCount(1, $repository->search(GameCode::fromString('yugioh'), 'legend', 1));
        self::assertSame([], $repository->search(GameCode::fromString('magic'), 'legend', 25));
    }

    public function test_search_treats_wildcards_as_text(): void
    {
        $this->saved('MAMO', 'Magnificent Mavens', '2024-02-02');

        self::assertSame([], $this->setRepository()->search(GameCode::fromString('yugioh'), '%%', 25));
        self::assertSame([], $this->setRepository()->search(GameCode::fromString('yugioh'), '.*', 25));
    }

    public function test_search_follows_a_renamed_set(): void
    {
        $repository = $this->setRepository();
        $set = $this->saved('MAMO', 'Old Name');
        $set->updateListing('Brand New', null, 10, 'Brand New');
        $repository->save($set);
        $this->forgetLoadedSets();

        self::assertSame([], $repository->search(GameCode::fromString('yugioh'), 'old', 25));
        self::assertSame(['MAMO'], $this->codes($repository->search(GameCode::fromString('yugioh'), 'brand', 25)));
    }

    public function test_search_short_query_returns_25_most_recent(): void
    {
        $repository = $this->setRepository();
        for ($i = 1; $i <= 30; ++$i) {
            $this->saved(\sprintf('S%02d', $i), 'Set '.$i, \sprintf('2020-01-%02d', $i));
        }
        $this->saved('NODATE', 'Undated', null);

        $found = $repository->search(GameCode::fromString('yugioh'), ' a ', 100);

        self::assertCount(25, $found);
        self::assertSame('S30', $found[0]->code());
        self::assertSame('S06', $found[24]->code());
        self::assertCount(3, $repository->search(GameCode::fromString('yugioh'), '', 3));
    }

    public function test_transition_to_queued_succeeds_once_from_listed(): void
    {
        $repository = $this->setRepository();
        $set = $this->saved('MAMO', 'Magnificent Mavens');

        self::assertTrue($repository->transitionToQueued($set->id(), false));
        self::assertFalse($repository->transitionToQueued($set->id(), false));
        self::assertFalse($repository->transitionToQueued($set->id(), true), 'a queued set is not queued again, even forced');
        $this->forgetLoadedSets();
        self::assertSame(SetStatus::Queued, $repository->get($set->id())->status());
    }

    public function test_transition_to_queued_keeps_a_loaded_set_consistent(): void
    {
        $repository = $this->setRepository();
        $set = $this->saved('MAMO', 'Magnificent Mavens');
        $loaded = $repository->get($set->id());

        self::assertTrue($repository->transitionToQueued($set->id(), false));

        self::assertSame(SetStatus::Queued, $repository->get($set->id())->status());
        // A later save of the already loaded set must not overwrite the queued status.
        $loaded->updateListing('Renamed', null, 12, 'Renamed');
        $repository->save($loaded);
        $this->forgetLoadedSets();
        self::assertSame(SetStatus::Queued, $repository->get($set->id())->status());
        self::assertSame('Renamed', $repository->get($set->id())->name());
    }

    public function test_transition_to_unknown_set_is_refused(): void
    {
        self::assertFalse($this->setRepository()->transitionToQueued(SetId::generate(), true));
    }

    public function test_transition_from_failed_is_allowed_and_from_ready_only_when_forced(): void
    {
        $repository = $this->setRepository();

        $failed = $this->saved('FAIL', 'Failed set');
        $failed->markQueued();
        $failed->markSyncing();
        $failed->markFailed(SyncError::SourceEmpty);
        $repository->save($failed);

        $ready = $this->saved('RDY', 'Ready set');
        $ready->markQueued();
        $ready->markSyncing();
        $ready->markReady(new \DateTimeImmutable('2026-03-01 10:00:00+00:00'));
        $repository->save($ready);

        $syncing = $this->saved('SYNC', 'Syncing set');
        $syncing->markSyncing();
        $repository->save($syncing);
        $this->forgetLoadedSets();

        self::assertTrue($repository->transitionToQueued($failed->id(), false));
        self::assertFalse($repository->transitionToQueued($ready->id(), false));
        self::assertSame(SetStatus::Ready, $repository->get($ready->id())->status());
        self::assertTrue($repository->transitionToQueued($ready->id(), true));
        self::assertSame(SetStatus::Queued, $repository->get($ready->id())->status());
        self::assertFalse($repository->transitionToQueued($syncing->id(), true));
    }

    public function test_fail_if_syncing_moves_a_syncing_set_to_failed(): void
    {
        $repository = $this->setRepository();
        $set = $this->saved('SYNC', 'Syncing set');
        $set->markSyncing();
        $repository->save($set);
        $loaded = $repository->get($set->id());

        $repository->failIfSyncing($set->id(), SyncError::SourceUnavailable);

        $current = $repository->get($set->id());
        self::assertSame(SetStatus::Failed, $current->status());
        self::assertSame(SyncError::SourceUnavailable, $current->syncError());
        // A later save of the already loaded set must not bring the syncing status back.
        $loaded->updateListing('Renamed', null, 12, 'Renamed');
        $repository->save($loaded);
        $this->forgetLoadedSets();
        $stored = $repository->get($set->id());
        self::assertSame(SetStatus::Failed, $stored->status());
        self::assertSame(SyncError::SourceUnavailable, $stored->syncError());
        self::assertSame('Renamed', $stored->name());
    }

    public function test_fail_if_syncing_changes_nothing_in_any_other_status(): void
    {
        $repository = $this->setRepository();
        $listed = $this->saved('LST', 'Listed set');
        $queued = $this->saved('QUE', 'Queued set');
        $repository->transitionToQueued($queued->id(), false);
        $ready = $this->saved('RDY', 'Ready set');
        $ready->markSyncing();
        $ready->markReady(new \DateTimeImmutable('2026-03-01 10:00:00+00:00'));
        $repository->save($ready);
        $failed = $this->saved('FAI', 'Failed set');
        $failed->markSyncing();
        $failed->markFailed(SyncError::SourceEmpty);
        $repository->save($failed);
        $this->forgetLoadedSets();

        foreach ([$listed, $queued, $ready, $failed] as $set) {
            $repository->failIfSyncing($set->id(), SyncError::SourceUnavailable);
        }
        $repository->failIfSyncing(SetId::generate(), SyncError::SourceUnavailable);
        $this->forgetLoadedSets();

        self::assertSame(SetStatus::Listed, $repository->get($listed->id())->status());
        self::assertSame(SetStatus::Queued, $repository->get($queued->id())->status());
        self::assertSame(SetStatus::Ready, $repository->get($ready->id())->status());
        self::assertNull($repository->get($ready->id())->syncError());
        self::assertSame(SetStatus::Failed, $repository->get($failed->id())->status());
        self::assertSame(SyncError::SourceEmpty, $repository->get($failed->id())->syncError());
    }

    public function test_tracked_sets_to_refresh_includes_demanded_or_enabled_failed_or_stale_and_excludes_untracked(): void
    {
        $repository = $this->setRepository();
        $before = new \DateTimeImmutable('2026-03-10 00:00:00+00:00');
        $stale = new \DateTimeImmutable('2026-03-01 00:00:00+00:00');
        $fresh = new \DateTimeImmutable('2026-03-15 00:00:00+00:00');

        $make = function (string $code, string $state, ?\DateTimeImmutable $syncedAt = null) use ($repository): Set {
            $set = $this->newSet($code, 'Set '.$code);
            if ('failed' === $state) {
                $set->markSyncing();
                $set->markFailed(SyncError::SourceUnavailable);
            } elseif ('ready' === $state) {
                $set->markSyncing();
                $set->markReady($syncedAt ?? new \DateTimeImmutable());
            }
            $repository->save($set);

            return $set;
        };

        $demandedFailed = $make('DFAIL', 'failed');
        $demandedStale = $make('DSTALE', 'ready', $stale);
        $enabledFailed = $make('EFAIL', 'failed');
        $enabledFailed->enable(true);
        $repository->save($enabledFailed);
        $enabledStale = $make('ESTALE', 'ready', $stale);
        $enabledStale->enable(true);
        $repository->save($enabledStale);
        $demandedFresh = $make('DFRESH', 'ready', $fresh);
        $demandedListed = $make('DLIST', 'listed');
        $untrackedFailed = $make('UFAIL', 'failed');
        $untrackedStale = $make('USTALE', 'ready', $stale);

        foreach ([$demandedFailed, $demandedStale, $demandedFresh, $demandedListed] as $set) {
            $this->demandRepository()->add('0199aaaa-bbbb-7ccc-8ddd-eeeeffff0001', $set->id());
        }
        $this->forgetLoadedSets();

        $codes = $this->codes($repository->trackedSetsToRefresh($before));
        sort($codes);

        self::assertSame(['DFAIL', 'DSTALE', 'EFAIL', 'ESTALE'], $codes);
        self::assertNotContains($untrackedFailed->code(), $codes);
        self::assertNotContains($untrackedStale->code(), $codes);
    }
}

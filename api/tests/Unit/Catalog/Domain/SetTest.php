<?php

declare(strict_types=1);

namespace App\Tests\Unit\Catalog\Domain;

use App\Catalog\Domain\Exception\InvalidSetTransition;
use App\Catalog\Domain\GameCode;
use App\Catalog\Domain\RegionalCodes;
use App\Catalog\Domain\Set;
use App\Catalog\Domain\SetId;
use App\Catalog\Domain\SetOrigin;
use App\Catalog\Domain\SetStatus;
use App\Catalog\Domain\SyncError;
use PHPUnit\Framework\TestCase;

final class SetTest extends TestCase
{
    private function listed(string $code = 'MAMO'): Set
    {
        return Set::list(
            SetId::generate(),
            GameCode::fromString('yugioh'),
            $code,
            'Maximum Mayhem',
            new \DateTimeImmutable('2026-01-01'),
            100,
            'Maximum Mayhem',
            new \DateTimeImmutable('2026-01-01 00:00:00+00:00'),
        );
    }

    public function test_listed_set_starts_listed_and_not_enabled(): void
    {
        $set = $this->listed();

        self::assertSame(SetStatus::Listed, $set->status());
        self::assertFalse($set->enabledByAdmin());
        self::assertNull($set->contentSyncedAt());
        self::assertNull($set->syncError());
        self::assertSame('yugioh', $set->game()->toString());
        self::assertSame(100, $set->declaredCardCount());
    }

    public function test_set_code_is_uppercased_and_trimmed(): void
    {
        self::assertSame('MAMO', $this->listed('  mamo ')->code());
    }

    public function test_update_listing_changes_the_mutable_fields_only(): void
    {
        $set = $this->listed();

        $set->updateListing('New name', null, 120, 'New name');

        self::assertSame('New name', $set->name());
        self::assertNull($set->releaseDate());
        self::assertSame(120, $set->declaredCardCount());
        self::assertSame('New name', $set->sourceRef());
        self::assertSame('MAMO', $set->code());
        self::assertSame(SetStatus::Listed, $set->status());
    }

    public function test_ready_records_content_synced_at_and_clears_error(): void
    {
        $set = $this->listed();
        $set->markSyncing(new \DateTimeImmutable('2026-01-01 00:00:00+00:00'));
        $set->markFailed(SyncError::SourceUnavailable, new \DateTimeImmutable('2026-01-01 00:00:00+00:00'));
        $set->markSyncing(new \DateTimeImmutable('2026-01-01 00:00:00+00:00'));
        $at = new \DateTimeImmutable('2026-12-19 10:00:00');

        $set->markReady($at);

        self::assertSame(SetStatus::Ready, $set->status());
        self::assertEquals($at, $set->contentSyncedAt());
        self::assertNull($set->syncError());
    }

    public function test_failed_keeps_the_error_code(): void
    {
        $set = $this->listed();
        $set->markSyncing(new \DateTimeImmutable('2026-01-01 00:00:00+00:00'));

        $set->markFailed(SyncError::InvalidSourceData, new \DateTimeImmutable('2026-01-01 00:00:00+00:00'));

        self::assertSame(SetStatus::Failed, $set->status());
        self::assertSame(SyncError::InvalidSourceData, $set->syncError());
    }

    public function test_failure_keeps_the_previous_content_synced_at(): void
    {
        $set = $this->listed();
        $set->markSyncing(new \DateTimeImmutable('2026-01-01 00:00:00+00:00'));
        $at = new \DateTimeImmutable('2026-12-01');
        $set->markReady($at);
        $set->markSyncing(new \DateTimeImmutable('2026-01-01 00:00:00+00:00'));

        $set->markFailed(SyncError::SourceEmpty, new \DateTimeImmutable('2026-01-01 00:00:00+00:00'));

        self::assertEquals($at, $set->contentSyncedAt());
    }

    public function test_ready_requires_syncing(): void
    {
        $this->expectException(InvalidSetTransition::class);

        $this->listed()->markReady(new \DateTimeImmutable());
    }

    public function test_failed_requires_syncing(): void
    {
        $this->expectException(InvalidSetTransition::class);

        $this->listed()->markFailed(SyncError::SourceEmpty, new \DateTimeImmutable('2026-01-01 00:00:00+00:00'));
    }

    public function test_queued_only_from_listed_or_failed_unless_forced(): void
    {
        $set = $this->listed();

        self::assertTrue($set->markQueued(new \DateTimeImmutable('2026-01-01 00:00:00+00:00')));
        self::assertSame(SetStatus::Queued, $set->status());
        self::assertFalse($set->markQueued(new \DateTimeImmutable('2026-01-01 00:00:00+00:00')));

        $set->markSyncing(new \DateTimeImmutable('2026-01-01 00:00:00+00:00'));
        $set->markReady(new \DateTimeImmutable());
        self::assertFalse($set->markQueued(new \DateTimeImmutable('2026-01-01 00:00:00+00:00')));
        self::assertTrue($set->markQueued(new \DateTimeImmutable('2026-01-01 00:00:00+00:00'), true));
        self::assertSame(SetStatus::Queued, $set->status());
    }

    public function test_forced_queue_also_recovers_a_set_stuck_in_queued_or_syncing(): void
    {
        $queued = $this->listed();
        $queued->markQueued(new \DateTimeImmutable('2026-01-01 00:00:00+00:00'));
        $syncing = $this->listed();
        $syncing->markSyncing(new \DateTimeImmutable('2026-01-01 00:00:00+00:00'));
        $at = new \DateTimeImmutable('2026-01-02 08:00:00+00:00');

        self::assertFalse($syncing->markQueued($at));
        self::assertSame(SetStatus::Syncing, $syncing->status());
        self::assertTrue($queued->markQueued($at, true));
        self::assertTrue($syncing->markQueued($at, true));
        self::assertSame(SetStatus::Queued, $syncing->status());
        self::assertEquals($at, $queued->statusChangedAt());
        self::assertEquals($at, $syncing->statusChangedAt());
    }

    public function test_every_status_change_records_when_it_happened(): void
    {
        $listedAt = new \DateTimeImmutable('2026-01-01 00:00:00+00:00');
        $set = $this->listed();
        self::assertEquals($listedAt, $set->statusChangedAt());

        $set->markQueued(new \DateTimeImmutable('2026-01-01 01:00:00+00:00'));
        self::assertEquals(new \DateTimeImmutable('2026-01-01 01:00:00+00:00'), $set->statusChangedAt());
        $set->markSyncing(new \DateTimeImmutable('2026-01-01 02:00:00+00:00'));
        self::assertEquals(new \DateTimeImmutable('2026-01-01 02:00:00+00:00'), $set->statusChangedAt());
        $set->markFailed(SyncError::SourceEmpty, new \DateTimeImmutable('2026-01-01 03:00:00+00:00'));
        self::assertEquals(new \DateTimeImmutable('2026-01-01 03:00:00+00:00'), $set->statusChangedAt());
        $set->markSyncing(new \DateTimeImmutable('2026-01-01 04:00:00+00:00'));
        $set->markReady(new \DateTimeImmutable('2026-01-01 05:00:00+00:00'));
        self::assertEquals(new \DateTimeImmutable('2026-01-01 05:00:00+00:00'), $set->statusChangedAt());

        $set->updateListing('Renamed', null, 1, 'Renamed');
        $set->enable(true);
        self::assertEquals(new \DateTimeImmutable('2026-01-01 05:00:00+00:00'), $set->statusChangedAt(), 'not a status change');
    }

    public function test_due_for_refresh_failed_stale_ready_or_stuck_queued_and_syncing(): void
    {
        $staleBefore = new \DateTimeImmutable('2026-03-10 00:00:00+00:00');
        $stuckBefore = new \DateTimeImmutable('2026-03-17 01:00:00+00:00');
        $old = new \DateTimeImmutable('2026-03-17 00:59:59+00:00');
        $recent = new \DateTimeImmutable('2026-03-17 01:00:00+00:00');

        $listed = $this->listed();
        $failed = $this->listed();
        $failed->markSyncing($recent);
        $failed->markFailed(SyncError::SourceUnavailable, $recent);
        $staleReady = $this->listed();
        $staleReady->markSyncing($old);
        $staleReady->markReady(new \DateTimeImmutable('2026-03-09 23:59:59+00:00'));
        $freshReady = $this->listed();
        $freshReady->markSyncing($old);
        $freshReady->markReady($staleBefore);
        $stuckQueued = $this->listed();
        $stuckQueued->markQueued($old);
        $recentQueued = $this->listed();
        $recentQueued->markQueued($recent);
        $stuckSyncing = $this->listed();
        $stuckSyncing->markSyncing($old);
        $recentSyncing = $this->listed();
        $recentSyncing->markSyncing($recent);

        self::assertFalse($listed->isDueForRefresh($staleBefore, $stuckBefore));
        self::assertTrue($failed->isDueForRefresh($staleBefore, $stuckBefore));
        self::assertTrue($staleReady->isDueForRefresh($staleBefore, $stuckBefore));
        self::assertFalse($freshReady->isDueForRefresh($staleBefore, $stuckBefore));
        self::assertTrue($stuckQueued->isDueForRefresh($staleBefore, $stuckBefore));
        self::assertFalse($recentQueued->isDueForRefresh($staleBefore, $stuckBefore));
        self::assertTrue($stuckSyncing->isDueForRefresh($staleBefore, $stuckBefore));
        self::assertFalse($recentSyncing->isDueForRefresh($staleBefore, $stuckBefore));
    }

    public function test_a_set_failed_with_an_empty_source_waits_a_week_before_the_daily_refresh_retries_it(): void
    {
        $staleBefore = new \DateTimeImmutable('2026-03-10 00:00:00+00:00');
        $stuckBefore = new \DateTimeImmutable('2026-03-17 01:00:00+00:00');

        $recentlyEmpty = $this->listed();
        $recentlyEmpty->markSyncing($staleBefore);
        $recentlyEmpty->markFailed(SyncError::SourceEmpty, $staleBefore);
        $longAgoEmpty = $this->listed();
        $longAgoEmpty->markSyncing($staleBefore);
        $longAgoEmpty->markFailed(SyncError::SourceEmpty, new \DateTimeImmutable('2026-03-09 23:59:59+00:00'));

        self::assertFalse($recentlyEmpty->isDueForRefresh($staleBefore, $stuckBefore));
        self::assertFalse($recentlyEmpty->markQueuedIfDue($staleBefore, $stuckBefore, $stuckBefore));
        self::assertTrue($longAgoEmpty->isDueForRefresh($staleBefore, $stuckBefore));
        self::assertTrue($recentlyEmpty->markQueued($stuckBefore, true), 'an administrator is not held back');
    }

    public function test_queue_if_due_queues_once_and_restarts_the_stuck_clock(): void
    {
        $staleBefore = new \DateTimeImmutable('2026-03-10 00:00:00+00:00');
        $stuckBefore = new \DateTimeImmutable('2026-03-17 01:00:00+00:00');
        $now = new \DateTimeImmutable('2026-03-17 04:00:00+00:00');
        $stuck = $this->listed();
        $stuck->markSyncing(new \DateTimeImmutable('2026-03-16 00:00:00+00:00'));
        $listed = $this->listed();

        self::assertTrue($stuck->markQueuedIfDue($staleBefore, $stuckBefore, $now));
        self::assertSame(SetStatus::Queued, $stuck->status());
        self::assertEquals($now, $stuck->statusChangedAt());
        self::assertFalse($stuck->markQueuedIfDue($staleBefore, $stuckBefore, $now), 'a second caller loses');
        self::assertFalse($listed->markQueuedIfDue($staleBefore, $stuckBefore, $now));
        self::assertSame(SetStatus::Listed, $listed->status());
    }

    public function test_enable_toggles_the_admin_flag(): void
    {
        $set = $this->listed();

        $set->enable(true);
        self::assertTrue($set->enabledByAdmin());

        $set->enable(false);
        self::assertFalse($set->enabledByAdmin());
    }

    public function test_the_images_of_a_set_of_the_game_source_are_kept_under_its_code(): void
    {
        self::assertSame('MAMO', Set::list(SetId::generate(), GameCode::fromString('yugioh'), 'mamo', 'M', null, 1, 'M', new \DateTimeImmutable('2026-01-01'))->imageFolder());
    }

    public function test_the_images_of_a_set_added_on_demand_are_kept_apart_from_any_code_even_once_it_moved(): void
    {
        $make = static fn (): Set => Set::addOnDemand(SetId::generate(), GameCode::fromString('yugioh'), SetOrigin::Yugipedia, 'TKN3', 'TKN3', 'EN', 'Token Pack Version 1.0', null, 7, 'ref', new \DateTimeImmutable('2026-01-01'));
        $set = $make();
        $folder = $set->imageFolder();

        // A path segment of the images route ([A-Z0-9-]{1,12}) no set code of a source looks like.
        self::assertMatchesRegularExpression('/\AOD-[0-9A-F]{9}\z/', $folder);
        $set->moveToCode('TKN3-2');
        self::assertSame($folder, $set->imageFolder());
        self::assertNotSame($folder, $make()->imageFolder());
    }

    public function test_a_set_starts_without_regional_codes(): void
    {
        self::assertTrue($this->listed()->regionalCodes()->isEmpty());
    }

    public function test_regional_codes_keep_only_those_differing_from_the_set_code(): void
    {
        $set = $this->listed('SDY');

        self::assertTrue($set->changeRegionalCodes(RegionalCodes::fromArray(['fr' => 'DDY', 'de' => 'SDY', 'it' => 'MIY'])));
        self::assertSame(['fr' => 'DDY', 'it' => 'MIY'], $set->regionalCodes()->toArray());
        self::assertFalse($set->changeRegionalCodes(RegionalCodes::fromArray(['it' => 'MIY', 'fr' => 'DDY', 'eu' => 'SDY'])), 'the same codes change nothing');
        self::assertTrue($set->changeRegionalCodes(RegionalCodes::none()));
        self::assertTrue($set->regionalCodes()->isEmpty());
    }

    public function test_a_content_merged_now_has_the_current_numbering(): void
    {
        $set = Set::list(SetId::generate(), GameCode::fromString('yugioh'), 'LOB', 'LOB', null, 126, 'ref', new \DateTimeImmutable('2026-01-01 00:00:00+00:00'));
        self::assertFalse($set->hasCurrentContentNumbering(), 'nothing merged yet');

        $set->markQueued(new \DateTimeImmutable('2026-12-31 00:00:00+00:00'));
        $set->markSyncing(new \DateTimeImmutable('2026-12-31 00:00:00+00:00'));
        $set->markReady(new \DateTimeImmutable('2026-12-31 00:00:00+00:00'));

        self::assertTrue($set->hasCurrentContentNumbering());
    }
}

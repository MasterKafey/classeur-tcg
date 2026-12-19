<?php

declare(strict_types=1);

namespace App\Tests\Unit\Catalog\Domain;

use App\Catalog\Domain\Exception\InvalidSetTransition;
use App\Catalog\Domain\GameCode;
use App\Catalog\Domain\Set;
use App\Catalog\Domain\SetId;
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
        $set->markSyncing();
        $set->markFailed(SyncError::SourceUnavailable);
        $set->markSyncing();
        $at = new \DateTimeImmutable('2026-12-19 10:00:00');

        $set->markReady($at);

        self::assertSame(SetStatus::Ready, $set->status());
        self::assertEquals($at, $set->contentSyncedAt());
        self::assertNull($set->syncError());
    }

    public function test_failed_keeps_the_error_code(): void
    {
        $set = $this->listed();
        $set->markSyncing();

        $set->markFailed(SyncError::InvalidSourceData);

        self::assertSame(SetStatus::Failed, $set->status());
        self::assertSame(SyncError::InvalidSourceData, $set->syncError());
    }

    public function test_failure_keeps_the_previous_content_synced_at(): void
    {
        $set = $this->listed();
        $set->markSyncing();
        $at = new \DateTimeImmutable('2026-12-01');
        $set->markReady($at);
        $set->markSyncing();

        $set->markFailed(SyncError::SourceEmpty);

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

        $this->listed()->markFailed(SyncError::SourceEmpty);
    }

    public function test_queued_only_from_listed_or_failed_unless_forced(): void
    {
        $set = $this->listed();

        self::assertTrue($set->markQueued());
        self::assertSame(SetStatus::Queued, $set->status());
        self::assertFalse($set->markQueued());
        self::assertFalse($set->markQueued(true));

        $set->markSyncing();
        $set->markReady(new \DateTimeImmutable());
        self::assertFalse($set->markQueued());
        self::assertTrue($set->markQueued(true));
        self::assertSame(SetStatus::Queued, $set->status());
    }

    public function test_enable_toggles_the_admin_flag(): void
    {
        $set = $this->listed();

        $set->enable(true);
        self::assertTrue($set->enabledByAdmin());

        $set->enable(false);
        self::assertFalse($set->enabledByAdmin());
    }
}

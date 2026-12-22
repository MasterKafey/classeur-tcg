<?php

declare(strict_types=1);

namespace App\Tests\Unit\Catalog\Application;

use App\Catalog\Application\Command\DownloadPrintingImages;
use App\Catalog\Application\Command\DownloadSetImages;
use App\Catalog\Application\Command\RefreshTrackedSets;
use App\Catalog\Application\Command\RefreshTrackedSetsHandler;
use App\Catalog\Application\Command\SyncSetContent;
use App\Catalog\Domain\Card;
use App\Catalog\Domain\CardId;
use App\Catalog\Domain\Finish;
use App\Catalog\Domain\GameCode;
use App\Catalog\Domain\LocalizedNames;
use App\Catalog\Domain\PrintingId;
use App\Catalog\Domain\RarityCode;
use App\Catalog\Domain\Set;
use App\Catalog\Domain\SetId;
use App\Catalog\Domain\SetStatus;
use App\Catalog\Domain\SyncError;
use App\Tests\Catalog\DetachedCardRepository;
use App\Tests\Catalog\DetachedSetRepository;
use App\Tests\Catalog\InMemory\InMemoryPrintingImageRepository;
use App\Tests\Catalog\InMemory\InMemorySetDemandRepository;
use App\Tests\Catalog\InMemory\InMemorySetDemandStore;
use App\Tests\Shared\FrozenClock;
use App\Tests\Shared\SpyAsyncCommandBus;
use PHPUnit\Framework\TestCase;

final class RefreshTrackedSetsHandlerTest extends TestCase
{
    private const USER = '0190a000-0000-7000-8000-000000000001';

    private DetachedSetRepository $sets;
    private DetachedCardRepository $cards;
    private InMemorySetDemandRepository $demands;
    private InMemoryPrintingImageRepository $printingImages;
    private SpyAsyncCommandBus $bus;
    private RefreshTrackedSetsHandler $handler;

    protected function setUp(): void
    {
        $store = new InMemorySetDemandStore();
        $this->sets = new DetachedSetRepository($store);
        $this->demands = new InMemorySetDemandRepository($store);
        $this->cards = new DetachedCardRepository();
        $this->printingImages = new InMemoryPrintingImageRepository($this->cards);
        $this->bus = new SpyAsyncCommandBus();
        $this->handler = new RefreshTrackedSetsHandler($this->sets, $this->cards, $this->printingImages, $this->bus, new FrozenClock('2026-12-19 04:30:00+00:00'));
    }

    public function test_refresh_tracked_sets_requeues_failed_and_stale_tracked_only(): void
    {
        $failed = $this->set('AFAIL', static fn (Set $s) => self::failed($s), demand: true);
        $stale = $this->set('BSTALE', static fn (Set $s) => self::ready($s, '2026-12-12 04:29:59+00:00'), admin: true);
        $this->set('CFRESH', static fn (Set $s) => self::ready($s, '2026-12-13 00:00:00+00:00'), demand: true);
        $this->set('DLIMIT', static fn (Set $s) => self::ready($s, '2026-12-12 04:30:00+00:00'), demand: true);
        $this->set('EUNTRACKEDFAIL', static fn (Set $s) => self::failed($s));
        $this->set('FUNTRACKEDOLD', static fn (Set $s) => self::ready($s, '2025-01-01'));
        $this->set('GSYNCING', static fn (Set $s) => $s->markSyncing(new \DateTimeImmutable('2026-12-19 01:30:00+00:00')), demand: true);
        $this->set('GQUEUED', static fn (Set $s) => $s->markQueued(new \DateTimeImmutable('2026-12-19 04:00:00+00:00')), demand: true);
        $this->set('HLISTED', null, demand: true);

        ($this->handler)(new RefreshTrackedSets());

        self::assertEquals([
            new SyncSetContent($failed->id()->toString()),
            new SyncSetContent($stale->id()->toString()),
        ], $this->bus->dispatched);
        self::assertSame(SetStatus::Queued, $this->sets->get($failed->id())->status());
        self::assertSame(SetStatus::Queued, $this->sets->get($stale->id())->status());
    }

    public function test_tracked_sets_stuck_in_queued_or_syncing_for_three_hours_are_queued_again(): void
    {
        $queued = $this->set('ASTUCKQ', static fn (Set $s) => $s->markQueued(new \DateTimeImmutable('2026-12-19 01:29:59+00:00')), demand: true);
        $syncing = $this->set('BSTUCKS', static fn (Set $s) => $s->markSyncing(new \DateTimeImmutable('2026-12-18 12:00:00+00:00')), admin: true);
        $this->set('CUNTRACKED', static fn (Set $s) => $s->markQueued(new \DateTimeImmutable('2026-12-01 00:00:00+00:00')));

        ($this->handler)(new RefreshTrackedSets());

        self::assertEquals([
            new SyncSetContent($queued->id()->toString()),
            new SyncSetContent($syncing->id()->toString()),
        ], $this->bus->dispatched);
        foreach ([$queued, $syncing] as $set) {
            $stored = $this->sets->get($set->id());
            self::assertSame(SetStatus::Queued, $stored->status());
            self::assertEquals(new \DateTimeImmutable('2026-12-19 04:30:00+00:00'), $stored->statusChangedAt(), 'the stuck clock restarts');
        }
    }

    public function test_a_set_requeued_meanwhile_by_someone_else_is_not_dispatched_twice(): void
    {
        $set = $this->set('ASTUCKQ', static fn (Set $s) => $s->markQueued(new \DateTimeImmutable('2026-12-19 00:00:00+00:00')), demand: true);

        ($this->handler)(new RefreshTrackedSets());
        ($this->handler)(new RefreshTrackedSets());

        self::assertEquals([new SyncSetContent($set->id()->toString())], $this->bus->dispatched);
    }

    public function test_tracked_ready_sets_with_a_missing_image_get_their_images_downloaded_again(): void
    {
        $missing = $this->set('AMISSING', static fn (Set $s) => self::ready($s, '2026-12-18 00:00:00+00:00'), demand: true);
        $complete = $this->set('BCOMPLETE', static fn (Set $s) => self::ready($s, '2026-12-18 00:00:00+00:00'), admin: true);
        $untracked = $this->set('CUNTRACKED', static fn (Set $s) => self::ready($s, '2026-12-18 00:00:00+00:00'));
        $failed = $this->set('DFAILED', static fn (Set $s) => self::failed($s), demand: true);
        $this->card($missing, '001', image: true);
        $this->card($missing, '002', image: false);
        $this->card($complete, '001', image: true);
        $this->card($untracked, '001', image: false);
        $this->card($failed, '001', image: false);

        ($this->handler)(new RefreshTrackedSets());

        self::assertEquals([
            new SyncSetContent($failed->id()->toString()),
            new DownloadSetImages($missing->id()->toString()),
        ], $this->bus->dispatched, 'a set queued again gets its images after its synchronisation');
    }

    public function test_tracked_ready_sets_with_a_printing_without_image_get_their_printing_images_downloaded_unless_tried_this_week(): void
    {
        $missing = $this->set('AMISSING', static fn (Set $s) => self::ready($s, '2026-12-18 00:00:00+00:00'), demand: true);
        $recent = $this->set('BRECENT', static fn (Set $s) => self::ready($s, '2026-12-18 00:00:00+00:00'), demand: true);
        $old = $this->set('COLD', static fn (Set $s) => self::ready($s, '2026-12-18 00:00:00+00:00'), admin: true);
        $complete = $this->set('DCOMPLETE', static fn (Set $s) => self::ready($s, '2026-12-18 00:00:00+00:00'), demand: true);
        $untracked = $this->set('EUNTRACKED', static fn (Set $s) => self::ready($s, '2026-12-18 00:00:00+00:00'));
        $this->printed($missing);
        $recentPrinting = $this->printed($recent);
        $oldPrinting = $this->printed($old);
        $completePrinting = $this->printed($complete);
        $this->printed($untracked);
        $this->printingImages->recordAttempt($recentPrinting, new \DateTimeImmutable('2026-12-18 04:30:00+00:00'));
        $this->printingImages->recordAttempt($oldPrinting, new \DateTimeImmutable('2026-12-12 04:29:59+00:00'));
        $this->printingImages->attach($completePrinting, 'yugioh/DCOMPLETE/001-UR.jpg');

        ($this->handler)(new RefreshTrackedSets());

        self::assertEquals([
            new DownloadPrintingImages($missing->id()->toString()),
            new DownloadPrintingImages($old->id()->toString()),
        ], $this->bus->dispatched);
    }

    public function test_an_image_not_found_is_not_tried_again_the_next_day_but_after_a_week(): void
    {
        $set = $this->set('ANOTFOUND', static fn (Set $s) => self::ready($s, '2026-12-18 00:00:00+00:00'), demand: true);
        $this->card($set, '001', image: false, attemptedAt: '2026-12-18 04:30:00+00:00');
        $this->card($set, '002', image: true);

        ($this->handler)(new RefreshTrackedSets());
        self::assertSame([], $this->bus->dispatched, 'tried yesterday: left alone');

        $exactlyAWeek = $this->set('BWEEK', static fn (Set $s) => self::ready($s, '2026-12-18 00:00:00+00:00'), demand: true);
        $this->card($exactlyAWeek, '001', image: false, attemptedAt: '2026-12-12 04:30:00+00:00');
        $justOver = $this->set('BOVER', static fn (Set $s) => self::ready($s, '2026-12-18 00:00:00+00:00'), demand: true);
        $this->card($justOver, '001', image: false, attemptedAt: '2026-12-12 04:29:59+00:00');
        $eightDaysAgo = $this->set('CEIGHT', static fn (Set $s) => self::ready($s, '2026-12-18 00:00:00+00:00'), demand: true);
        $this->card($eightDaysAgo, '001', image: false, attemptedAt: '2026-12-11 04:30:00+00:00');
        $mixed = $this->set('DMIXED', static fn (Set $s) => self::ready($s, '2026-12-18 00:00:00+00:00'), demand: true);
        $this->card($mixed, '001', image: false, attemptedAt: '2026-12-18 04:30:00+00:00');
        $this->card($mixed, '002', image: false);

        ($this->handler)(new RefreshTrackedSets());

        self::assertEquals([
            new DownloadSetImages($justOver->id()->toString()),
            new DownloadSetImages($eightDaysAgo->id()->toString()),
            new DownloadSetImages($mixed->id()->toString()),
        ], $this->bus->dispatched, 'more than a week after the attempt, or a card never tried');
    }

    public function test_a_set_whose_source_was_empty_is_retried_only_a_week_later(): void
    {
        $recent = $this->set('AEMPTYRECENT', static fn (Set $s) => self::failed($s, SyncError::SourceEmpty, '2026-12-12 04:30:01+00:00'), demand: true);
        $old = $this->set('BEMPTYOLD', static fn (Set $s) => self::failed($s, SyncError::SourceEmpty, '2026-12-12 04:29:59+00:00'), demand: true);
        $unavailable = $this->set('CUNAVAILABLE', static fn (Set $s) => self::failed($s, SyncError::SourceUnavailable, '2026-12-18 04:30:00+00:00'), demand: true);

        ($this->handler)(new RefreshTrackedSets());

        self::assertEquals([
            new SyncSetContent($old->id()->toString()),
            new SyncSetContent($unavailable->id()->toString()),
        ], $this->bus->dispatched);
        self::assertSame(SetStatus::Failed, $this->sets->get($recent->id())->status());
    }

    public function test_nothing_to_refresh_queues_nothing(): void
    {
        ($this->handler)(new RefreshTrackedSets());

        self::assertSame([], $this->bus->dispatched);
    }

    /** @param (callable(Set): mixed)|null $prepare */
    private function set(string $code, ?callable $prepare, bool $demand = false, bool $admin = false): Set
    {
        $set = Set::list(SetId::generate(), GameCode::fromString('yugioh'), $code, $code, null, 10, $code, new \DateTimeImmutable('2026-01-01 00:00:00+00:00'));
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

    private function printed(Set $set): PrintingId
    {
        $id = $this->card($set, '001', image: true, rarity: 'UR');
        self::assertNotNull($id);

        return $id;
    }

    private function card(Set $set, string $number, bool $image, ?string $attemptedAt = null, ?string $rarity = null): ?PrintingId
    {
        $card = Card::create(CardId::generate(), $set->id(), $number, LocalizedNames::fromArray(['en' => 'Card '.$number]), [], $number);
        if ($image) {
            $card->attachImage('yugioh/'.$set->code().'/'.$number.'.jpg');
        }
        if (null !== $attemptedAt) {
            $card->recordImageAttempt(new \DateTimeImmutable($attemptedAt));
        }
        $printing = null !== $rarity ? $card->addPrinting(RarityCode::fromString($rarity), Finish::Normal) : null;
        $this->cards->seed($card);

        return $printing?->id();
    }

    private static function failed(Set $set, SyncError $error = SyncError::SourceUnavailable, string $at = '2026-01-01 00:00:00+00:00'): void
    {
        $set->markSyncing(new \DateTimeImmutable('2026-01-01 00:00:00+00:00'));
        $set->markFailed($error, new \DateTimeImmutable($at));
    }

    private static function ready(Set $set, string $at): void
    {
        $set->markSyncing(new \DateTimeImmutable('2026-01-01 00:00:00+00:00'));
        $set->markReady(new \DateTimeImmutable($at));
    }
}

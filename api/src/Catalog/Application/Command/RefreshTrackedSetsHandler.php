<?php

declare(strict_types=1);

namespace App\Catalog\Application\Command;

use App\Catalog\Application\Port\PrintingImageRepository;
use App\Catalog\Domain\Port\CardRepository;
use App\Catalog\Domain\Port\SetRepository;
use App\Shared\Application\AsyncCommandBus;
use App\Shared\Application\CommandHandler;
use App\Shared\Domain\Clock;

/**
 * Daily care of the followed sets; the sets nobody follows any more are left as they are.
 *  - Queued again: failed (a source found empty only a week after, the same delay as a stale content), content more
 *    than a week old, or stuck in queued or syncing for more than STUCK_AFTER.
 *  - Images downloaded again: ready sets that still have a card without image (image host down when the set
 *    became ready, a lost or failed DownloadSetImages job...), except the cards whose download failed within the last
 *    week (image not found: not tried every day).
 * Printing images (one per rarity of a card, DownloadPrintingImages) follow the same rule: a printing without image
 * is tried again only when it was never attempted or its last attempt is more than a week old.
 * An administrator's forced synchronisation (ForceSetSync) ignores both delays: the set is queued whatever its failure,
 * and the DownloadSetImages job it ends with tries every card without image.
 */
final readonly class RefreshTrackedSetsHandler implements CommandHandler
{
    public const MAX_AGE = '-7 days';

    /**
     * A set leaves queued or syncing within minutes when its job runs. Still there after this long, its job is gone
     * (lost from the queue, crashed before marking the set syncing, a worker killed mid-run...): it is queued again.
     * A run still alive by then is harmless, merges being serialised per set.
     */
    public const STUCK_AFTER = '-3 hours';

    public function __construct(
        private SetRepository $sets,
        private CardRepository $cards,
        private PrintingImageRepository $printingImages,
        private AsyncCommandBus $bus,
        private Clock $clock,
    ) {
    }

    public function __invoke(RefreshTrackedSets $command): void
    {
        $now = $this->clock->now();
        $staleBefore = $now->modify(self::MAX_AGE);
        $stuckBefore = $now->modify(self::STUCK_AFTER);

        foreach ($this->sets->trackedSetsToRefresh($staleBefore, $stuckBefore) as $set) {
            // Checked again atomically: of two concurrent callers, only one queues the set.
            if ($this->sets->requeueIfDue($set->id(), $staleBefore, $stuckBefore, $now)) {
                $this->bus->dispatchAsync(new SyncSetContent($set->id()->toString()));
            }
        }

        foreach ($this->cards->setIdsWithMissingImages($this->sets->trackedReadySetIds(), $staleBefore) as $setId) {
            $this->bus->dispatchAsync(new DownloadSetImages($setId->toString()));
        }

        foreach ($this->printingImages->setIdsWithMissingPrintingImages($this->sets->trackedReadySetIds(), $staleBefore) as $setId) {
            $this->bus->dispatchAsync(new DownloadPrintingImages($setId->toString()));
        }
    }
}

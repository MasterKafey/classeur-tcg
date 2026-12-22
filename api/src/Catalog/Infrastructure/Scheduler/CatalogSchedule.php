<?php

declare(strict_types=1);

namespace App\Catalog\Infrastructure\Scheduler;

use App\Catalog\Application\Command\RefreshTrackedSets;
use App\Catalog\Application\Command\SyncSetList;
use App\Catalog\Application\Port\GameRegistry;
use Symfony\Component\Scheduler\Attribute\AsSchedule;
use Symfony\Component\Scheduler\RecurringMessage;
use Symfony\Component\Scheduler\Schedule;
use Symfony\Component\Scheduler\ScheduleProviderInterface;
use Symfony\Contracts\Cache\CacheInterface;

/**
 * Daily synchronisation, consumed by the worker (transport scheduler_catalog):
 * - 04:00 Paris: the set list of every game (the schedule follows the registry, no game is named here);
 * - 04:30 Paris: the content of the sets somebody follows.
 *
 * The schedule is stateful (cache.app): a run missed while the worker was down is played once on restart.
 * Single worker assumed (no lock component installed): two workers would both play the messages.
 */
#[AsSchedule('catalog')]
final readonly class CatalogSchedule implements ScheduleProviderInterface
{
    public function __construct(
        private GameRegistry $games,
        private CacheInterface $cache,
    ) {
    }

    public function getSchedule(): Schedule
    {
        $paris = new \DateTimeZone('Europe/Paris');
        $schedule = new Schedule();

        foreach ($this->games->all() as $module) {
            $schedule->add(RecurringMessage::cron('0 4 * * *', new SyncSetList($module->code()->toString()), $paris));
        }
        $schedule->add(RecurringMessage::cron('30 4 * * *', new RefreshTrackedSets(), $paris));

        return $schedule->stateful($this->cache)->processOnlyLastMissedRun(true);
    }
}

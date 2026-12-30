<?php

declare(strict_types=1);

namespace App\Catalog\Infrastructure\Scheduler;

use App\Catalog\Application\Command\RefreshTrackedSets;
use App\Catalog\Application\Command\SyncRegionalCodes;
use App\Catalog\Application\Command\SyncSetList;
use App\Catalog\Application\Port\GameRegistry;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Scheduler\Attribute\AsSchedule;
use Symfony\Component\Scheduler\RecurringMessage;
use Symfony\Component\Scheduler\Schedule;
use Symfony\Component\Scheduler\ScheduleProviderInterface;
use Symfony\Contracts\Cache\CacheInterface;

/**
 * Daily synchronisation, consumed by the worker (transport scheduler_catalog):
 * - 04:00 Paris: the set list of every game (the schedule follows the registry, no game is named here);
 * - 04:30 Paris: the content of the sets somebody follows;
 * - Mondays 05:00 Paris: the regional codes of the sets, for the games that have a source of them (Yugipedia changes
 *   little, and the new sets of the week are listed by then). Not with the fixture catalog (CATALOG_SOURCE=fixture,
 *   the e2e stacks): its demo regional codes would give a French numbering to the demo sets behind the journeys' back.
 *
 * The schedule is stateful (cache.app): a run missed while the worker was down is played once on restart.
 * Several workers may consume the transport: the schedule holds a lock (PostgreSQL advisory lock, see lock.yaml), so
 * only one of them plays the messages.
 */
#[AsSchedule('catalog')]
final readonly class CatalogSchedule implements ScheduleProviderInterface
{
    public function __construct(
        private GameRegistry $games,
        private CacheInterface $cache,
        private LockFactory $lockFactory,
        /** "fixture" in the e2e stacks: the regional codes are not scheduled then. */
        #[Autowire(env: 'CATALOG_SOURCE')]
        private string $catalogSource = 'ygoprodeck',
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
        foreach ($this->games->all() as $module) {
            if ('fixture' !== $this->catalogSource && null !== $module->regionalCodes()) {
                $schedule->add(RecurringMessage::cron('0 5 * * 1', new SyncRegionalCodes($module->code()->toString()), $paris));
            }
        }

        return $schedule->stateful($this->cache)
            ->processOnlyLastMissedRun(true)
            ->lock($this->lockFactory->createLock('schedule_catalog'));
    }
}

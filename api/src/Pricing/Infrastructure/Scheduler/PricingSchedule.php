<?php

declare(strict_types=1);

namespace App\Pricing\Infrastructure\Scheduler;

use App\Pricing\Application\Command\RefreshPrices;
use App\Pricing\Application\Port\PricingModules;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Messenger\Message\RedispatchMessage;
use Symfony\Component\Scheduler\Attribute\AsSchedule;
use Symfony\Component\Scheduler\RecurringMessage;
use Symfony\Component\Scheduler\Schedule;
use Symfony\Component\Scheduler\ScheduleProviderInterface;
use Symfony\Contracts\Cache\CacheInterface;

/**
 * Daily prices, consumed by the worker (transport scheduler_pricing): 06:00 Paris, after the catalogue
 * synchronisation (04:00 and 04:30), one refresh per game that has a pricing module. A second run at 14:00 catches
 * up a morning run that failed after its retries; it does nothing when the prices of the day are already recorded
 * (decided by the handler, from the stored prices).
 *
 * Each RefreshPrices is re-sent to the transport of the queued commands (RedispatchMessage): handled inline by the
 * scheduler receiver, a Cardmarket failure would be neither retried nor kept; on the async transport it follows its
 * retry strategy, then lands in "failed".
 *
 * The schedule is stateful (cache.app): a run missed while the worker was down is played once on restart.
 * Several workers may consume the transport: the schedule holds a lock (PostgreSQL advisory lock, see lock.yaml), so
 * only one of them plays the messages.
 */
#[AsSchedule('pricing')]
final readonly class PricingSchedule implements ScheduleProviderInterface
{
    public function __construct(
        private PricingModules $modules,
        private CacheInterface $cache,
        private LockFactory $lockFactory,
        #[Autowire('%app.async_command_transport%')]
        private string $transport,
    ) {
    }

    public function getSchedule(): Schedule
    {
        $paris = new \DateTimeZone('Europe/Paris');
        $schedule = new Schedule();

        foreach ($this->modules->all() as $module) {
            $schedule->add(RecurringMessage::cron('0 6 * * *', new RedispatchMessage(new RefreshPrices($module->code()), $this->transport), $paris));
            $schedule->add(RecurringMessage::cron('0 14 * * *', new RedispatchMessage(new RefreshPrices($module->code(), skipIfPricedToday: true), $this->transport), $paris));
        }

        return $schedule->stateful($this->cache)
            ->processOnlyLastMissedRun(true)
            ->lock($this->lockFactory->createLock('schedule_pricing'));
    }
}

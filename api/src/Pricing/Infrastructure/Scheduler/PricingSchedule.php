<?php

declare(strict_types=1);

namespace App\Pricing\Infrastructure\Scheduler;

use App\Pricing\Application\Command\RefreshPrices;
use App\Pricing\Application\Port\PricingModules;
use Symfony\Component\Scheduler\Attribute\AsSchedule;
use Symfony\Component\Scheduler\RecurringMessage;
use Symfony\Component\Scheduler\Schedule;
use Symfony\Component\Scheduler\ScheduleProviderInterface;
use Symfony\Contracts\Cache\CacheInterface;

/**
 * Daily prices, consumed by the worker (transport scheduler_pricing): 06:00 Paris, after the catalogue
 * synchronisation (04:00 and 04:30), one refresh per game that has a pricing module.
 *
 * The schedule is stateful (cache.app): a run missed while the worker was down is played once on restart.
 * Single worker assumed (no lock component installed): two workers would both play the messages.
 */
#[AsSchedule('pricing')]
final readonly class PricingSchedule implements ScheduleProviderInterface
{
    public function __construct(
        private PricingModules $modules,
        private CacheInterface $cache,
    ) {
    }

    public function getSchedule(): Schedule
    {
        $paris = new \DateTimeZone('Europe/Paris');
        $schedule = new Schedule();

        foreach ($this->modules->all() as $module) {
            $schedule->add(RecurringMessage::cron('0 6 * * *', new RefreshPrices($module->code()), $paris));
        }

        return $schedule->stateful($this->cache)->processOnlyLastMissedRun(true);
    }
}

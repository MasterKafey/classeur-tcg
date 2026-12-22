<?php

declare(strict_types=1);

namespace App\Identity\Infrastructure\Scheduler;

use App\Identity\Application\Command\PurgeStaleAccounts;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Scheduler\Attribute\AsSchedule;
use Symfony\Component\Scheduler\RecurringMessage;
use Symfony\Component\Scheduler\Schedule;
use Symfony\Component\Scheduler\ScheduleProviderInterface;
use Symfony\Contracts\Cache\CacheInterface;

/**
 * Daily purge (same work as bin/console app:identity:purge: expired tokens, unconfirmed accounts, expired rate-limiter
 * states), consumed by the worker (transport scheduler_identity): 04:00 Paris.
 *
 * The schedule is stateful (cache.app): a run missed while the worker was down is played once on restart.
 * Several workers may consume the transport: the schedule holds a lock (PostgreSQL advisory lock, see lock.yaml), so
 * only one of them plays the message.
 */
#[AsSchedule('identity')]
final readonly class IdentitySchedule implements ScheduleProviderInterface
{
    public function __construct(
        private CacheInterface $cache,
        private LockFactory $lockFactory,
    ) {
    }

    public function getSchedule(): Schedule
    {
        return (new Schedule())
            ->add(RecurringMessage::cron('0 4 * * *', new PurgeStaleAccounts(), new \DateTimeZone('Europe/Paris')))
            ->stateful($this->cache)
            ->processOnlyLastMissedRun(true)
            ->lock($this->lockFactory->createLock('schedule_identity'));
    }
}

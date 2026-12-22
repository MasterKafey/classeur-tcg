<?php

declare(strict_types=1);

namespace App\Tests\Integration\Shared;

use App\Catalog\Infrastructure\Scheduler\CatalogSchedule;
use App\Identity\Infrastructure\Scheduler\IdentitySchedule;
use App\Pricing\Infrastructure\Scheduler\PricingSchedule;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Scheduler\Generator\MessageGenerator;
use Symfony\Component\Scheduler\RecurringMessage;
use Symfony\Component\Scheduler\Schedule;
use Symfony\Component\Scheduler\ScheduleProviderInterface;

/**
 * Several workers consume the scheduler transports: a schedule holds a lock, so only one worker plays its messages.
 */
final class ScheduleLockTest extends KernelTestCase
{
    /**
     * @return iterable<string, array{class-string<ScheduleProviderInterface>}>
     */
    public static function schedules(): iterable
    {
        yield 'catalog' => [CatalogSchedule::class];
        yield 'pricing' => [PricingSchedule::class];
        yield 'identity' => [IdentitySchedule::class];
    }

    /**
     * @param class-string<ScheduleProviderInterface> $provider
     */
    #[DataProvider('schedules')]
    public function test_the_schedule_of_each_worker_holds_the_same_lock(string $provider): void
    {
        $schedules = self::getContainer()->get($provider);
        \assert($schedules instanceof ScheduleProviderInterface);

        // Two workers build the schedule each: same lock resource, different owners.
        $firstLock = $schedules->getSchedule()->getLock();
        $secondLock = $schedules->getSchedule()->getLock();
        self::assertNotNull($firstLock);
        self::assertNotNull($secondLock);

        try {
            self::assertTrue($firstLock->acquire());
            self::assertFalse($secondLock->acquire());
        } finally {
            $firstLock->release();
            $secondLock->release();
        }
    }

    public function test_the_second_worker_skips_the_runs_while_the_first_holds_the_lock(): void
    {
        $locks = self::getContainer()->get(LockFactory::class);
        $provider = new class($locks) implements ScheduleProviderInterface {
            public function __construct(private readonly LockFactory $locks)
            {
            }

            public function getSchedule(): Schedule
            {
                return (new Schedule())
                    ->add(RecurringMessage::every('1 minute', new \stdClass()))
                    ->lock($this->locks->createLock('schedule_lock_test'));
            }
        };

        $clock = new MockClock('2026-12-22 10:00:00');
        $first = new MessageGenerator($provider, 'lock_test', $clock);
        $second = new MessageGenerator($provider, 'lock_test', $clock);

        try {
            // The first worker takes the lock on its first tick and keeps it until the next run.
            self::assertSame([], iterator_to_array($first->getMessages(), false));
            self::assertSame([], iterator_to_array($second->getMessages(), false));

            $clock->modify('+61 seconds');

            self::assertCount(1, iterator_to_array($first->getMessages(), false));
            self::assertSame([], iterator_to_array($second->getMessages(), false));
        } finally {
            $first->getSchedule()->getLock()?->release();
        }
    }
}

<?php

declare(strict_types=1);

namespace App\Tests\Integration\Catalog;

use App\Catalog\Application\Command\RefreshTrackedSets;
use App\Catalog\Application\Command\SyncRegionalCodes;
use App\Catalog\Application\Command\SyncSetList;
use App\Catalog\Application\Port\GameRegistry;
use App\Catalog\Infrastructure\Scheduler\CatalogSchedule;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Stamp\HandledStamp;
use Symfony\Component\Scheduler\Trigger\CronExpressionTrigger;

final class CatalogScheduleTest extends KernelTestCase
{
    public function test_regional_codes_are_not_scheduled_with_the_fixture_catalog(): void
    {
        // The e2e stacks run on the fixture catalog: its demo French numbering must not reach DEMO1 on a Monday.
        $recurring = self::getContainer()->get(CatalogSchedule::class)->getSchedule()->getRecurringMessages();

        foreach ($recurring as $message) {
            $trigger = $message->getTrigger();
            $messages = iterator_to_array($message->getProvider()->getMessages(new \Symfony\Component\Scheduler\Generator\MessageContext('catalog', 'id', $trigger, new \DateTimeImmutable())), false);
            self::assertNotInstanceOf(SyncRegionalCodes::class, $messages[0]);
        }
        self::assertCount(\count(self::getContainer()->get(GameRegistry::class)->all()) + 1, $recurring);
    }

    public function test_schedule_contains_daily_set_list_per_game_and_refresh(): void
    {
        $container = self::getContainer();
        $schedule = new CatalogSchedule($container->get(GameRegistry::class), $container->get('cache.app'), $container->get(LockFactory::class), catalogSource: 'ygoprodeck');
        $recurring = array_values($schedule->getSchedule()->getRecurringMessages());

        $games = array_map(static fn ($module) => $module->code()->toString(), self::getContainer()->get(GameRegistry::class)->all());
        self::assertNotSame([], $games);
        $withRegionalCodes = array_values(array_map(
            static fn ($module) => $module->code()->toString(),
            array_filter(self::getContainer()->get(GameRegistry::class)->all(), static fn ($module) => null !== $module->regionalCodes()),
        ));
        self::assertSame(['yugioh'], $withRegionalCodes);
        self::assertCount(\count($games) + 1 + \count($withRegionalCodes), $recurring);

        $setLists = [];
        $regionalCodes = [];
        $refreshes = 0;
        foreach ($recurring as $message) {
            $trigger = $message->getTrigger();
            self::assertInstanceOf(CronExpressionTrigger::class, $trigger);
            $messages = iterator_to_array($message->getProvider()->getMessages(new \Symfony\Component\Scheduler\Generator\MessageContext('catalog', 'id', $trigger, new \DateTimeImmutable())), false);
            self::assertCount(1, $messages);
            if ($messages[0] instanceof SyncRegionalCodes) {
                // Weekly, Monday 05:00 in Paris.
                self::assertSame('0 5 * * 1', (string) $trigger);
                $regionalCodes[] = $messages[0]->game;
                $next = $trigger->getNextRunDate(new \DateTimeImmutable('2026-12-19 12:00:00', new \DateTimeZone('UTC')));
                self::assertSame('2026-12-21 05:00 Europe/Paris', $next?->format('Y-m-d H:i e'));
                continue;
            }
            if ($messages[0] instanceof SyncSetList) {
                self::assertSame('0 4 * * *', (string) $trigger);
                $setLists[] = $messages[0]->game;
            } else {
                self::assertInstanceOf(RefreshTrackedSets::class, $messages[0]);
                self::assertSame('30 4 * * *', (string) $trigger);
                ++$refreshes;
            }
            // 04:00 in Paris, not in UTC.
            $next = $trigger->getNextRunDate(new \DateTimeImmutable('2026-12-19 12:00:00', new \DateTimeZone('UTC')));
            self::assertNotNull($next);
            self::assertSame('Europe/Paris', $next->getTimezone()->getName());
            self::assertSame('04', $next->format('H'));
        }

        self::assertEqualsCanonicalizing($games, $setLists);
        self::assertSame($withRegionalCodes, $regionalCodes);
        self::assertSame(1, $refreshes);
    }

    public function test_scheduled_messages_are_handled_by_the_command_bus_handlers(): void
    {
        // What the worker does with a message of scheduler_catalog: no bus stamp, so the routable bus picks the default bus.
        $bus = self::getContainer()->get('messenger.routable_message_bus');

        foreach ([new RefreshTrackedSets(), new SyncSetList('yugioh'), new SyncRegionalCodes('yugioh')] as $message) {
            // NoHandlerForMessageException (command.bus requires a handler) would fail the test.
            $envelope = $bus->dispatch(new Envelope($message));
            self::assertNotEmpty($envelope->all(HandledStamp::class), $message::class.' was not handled');
        }
    }
}

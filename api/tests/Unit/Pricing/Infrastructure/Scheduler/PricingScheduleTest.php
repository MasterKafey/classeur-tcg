<?php

declare(strict_types=1);

namespace App\Tests\Unit\Pricing\Infrastructure\Scheduler;

use App\Pricing\Application\Command\RefreshPrices;
use App\Pricing\Application\Port\PricingModule;
use App\Pricing\Domain\Matching\MappingStrategy;
use App\Pricing\Domain\Matching\NameAndOrderMatcher;
use App\Pricing\Infrastructure\Scheduler\PricingSchedule;
use App\Tests\Pricing\FixedPricingModules;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\Store\InMemoryStore;
use Symfony\Component\Messenger\Message\RedispatchMessage;
use Symfony\Component\Scheduler\Generator\MessageContext;
use Symfony\Component\Scheduler\Trigger\CronExpressionTrigger;

final class PricingScheduleTest extends TestCase
{
    public function test_two_daily_refreshes_per_pricing_module_at_6_and_14_in_paris(): void
    {
        $modules = new FixedPricingModules($this->module('yugioh', 3), $this->module('magic', 1));

        $recurring = array_values((new PricingSchedule($modules, new ArrayAdapter(), new LockFactory(new InMemoryStore()), 'async'))->getSchedule()->getRecurringMessages());

        self::assertCount(4, $recurring);
        $seen = [];
        foreach ($recurring as $message) {
            $trigger = $message->getTrigger();
            self::assertInstanceOf(CronExpressionTrigger::class, $trigger);
            $messages = iterator_to_array($message->getProvider()->getMessages(new MessageContext('pricing', 'id', $trigger, new \DateTimeImmutable())), false);
            self::assertCount(1, $messages);
            // Re-sent to the async transport: a failure of Cardmarket is retried there, then kept in "failed".
            self::assertInstanceOf(RedispatchMessage::class, $messages[0]);
            self::assertSame('async', $messages[0]->transportNames);
            $refresh = $messages[0]->envelope;
            self::assertInstanceOf(RefreshPrices::class, $refresh);
            self::assertNull($refresh->setIds);
            $seen[] = [$refresh->game, (string) $trigger, $refresh->skipIfPricedToday];

            // In Paris, not in UTC.
            $next = $trigger->getNextRunDate(new \DateTimeImmutable('2026-12-19 04:00:00', new \DateTimeZone('UTC')));
            self::assertNotNull($next);
            self::assertSame('Europe/Paris', $next->getTimezone()->getName());
            self::assertSame('0 6 * * *' === (string) $trigger ? '2026-12-19 06:00' : '2026-12-19 14:00', $next->format('Y-m-d H:i'));
        }
        // The catch-up of 14:00 does nothing when the 06:00 run has recorded the prices of the day.
        self::assertEqualsCanonicalizing([
            ['yugioh', '0 6 * * *', false], ['magic', '0 6 * * *', false],
            ['yugioh', '0 14 * * *', true], ['magic', '0 14 * * *', true],
        ], $seen);
    }

    private function module(string $code, int $cardmarketGameId): PricingModule
    {
        return new readonly class($code, $cardmarketGameId) implements PricingModule {
            public function __construct(private string $code, private int $cardmarketGameId)
            {
            }

            public function code(): string
            {
                return $this->code;
            }

            public function cardmarketGameId(): int
            {
                return $this->cardmarketGameId;
            }

            public function separateEditions(): array
            {
                return [];
            }

            public function mappingStrategy(): MappingStrategy
            {
                return new NameAndOrderMatcher();
            }
        };
    }
}

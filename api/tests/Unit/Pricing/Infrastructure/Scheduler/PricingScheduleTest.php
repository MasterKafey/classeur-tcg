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
use Symfony\Component\Messenger\Message\RedispatchMessage;
use Symfony\Component\Scheduler\Generator\MessageContext;
use Symfony\Component\Scheduler\Trigger\CronExpressionTrigger;

final class PricingScheduleTest extends TestCase
{
    public function test_one_daily_refresh_per_pricing_module_at_6_in_paris(): void
    {
        $modules = new FixedPricingModules($this->module('yugioh', 3), $this->module('magic', 1));

        $recurring = array_values((new PricingSchedule($modules, new ArrayAdapter(), 'async'))->getSchedule()->getRecurringMessages());

        self::assertCount(2, $recurring);
        $games = [];
        foreach ($recurring as $message) {
            $trigger = $message->getTrigger();
            self::assertInstanceOf(CronExpressionTrigger::class, $trigger);
            self::assertSame('0 6 * * *', (string) $trigger);
            $messages = iterator_to_array($message->getProvider()->getMessages(new MessageContext('pricing', 'id', $trigger, new \DateTimeImmutable())), false);
            self::assertCount(1, $messages);
            // Re-sent to the async transport: a failure of Cardmarket is retried there, then kept in "failed".
            self::assertInstanceOf(RedispatchMessage::class, $messages[0]);
            self::assertSame('async', $messages[0]->transportNames);
            $refresh = $messages[0]->envelope;
            self::assertInstanceOf(RefreshPrices::class, $refresh);
            self::assertNull($refresh->setIds);
            $games[] = $refresh->game;

            // 06:00 in Paris, not in UTC.
            $next = $trigger->getNextRunDate(new \DateTimeImmutable('2026-12-19 12:00:00', new \DateTimeZone('UTC')));
            self::assertNotNull($next);
            self::assertSame('Europe/Paris', $next->getTimezone()->getName());
            self::assertSame('2026-12-20 06:00', $next->format('Y-m-d H:i'));
        }
        self::assertSame(['yugioh', 'magic'], $games);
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

            public function mappingStrategy(): MappingStrategy
            {
                return new NameAndOrderMatcher();
            }
        };
    }
}

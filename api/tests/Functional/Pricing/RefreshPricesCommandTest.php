<?php

declare(strict_types=1);

namespace App\Tests\Functional\Pricing;

use App\Pricing\Application\Command\RefreshPrices;
use App\Pricing\Domain\Port\MarketProductRepository;
use App\Pricing\Infrastructure\Scheduler\PricingSchedule;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Message\RedispatchMessage;
use Symfony\Component\Messenger\Stamp\HandledStamp;
use Symfony\Component\Scheduler\Generator\MessageContext;

final class RefreshPricesCommandTest extends KernelTestCase
{
    protected function setUp(): void
    {
        self::bootKernel();
        // The fixture source is the only one a test may use.
        self::assertSame('fixture', $_SERVER['PRICE_SOURCE'] ?? $_ENV['PRICE_SOURCE'] ?? null);
    }

    public function test_the_command_refreshes_synchronously(): void
    {
        $tester = $this->tester();

        self::assertSame(0, $tester->execute(['game' => 'yugioh']));

        self::assertStringContainsString('Cotes de yugioh mises à jour', $tester->getDisplay());
        self::assertTrue(self::getContainer()->get(MarketProductRepository::class)->exists('yugioh', 990001));
    }

    public function test_a_game_without_pricing_exits_1(): void
    {
        $tester = $this->tester();

        self::assertSame(1, $tester->execute(['game' => 'nope']));
        self::assertStringContainsString('nope', $tester->getDisplay());
    }

    public function test_the_container_schedule_refreshes_yugioh_and_the_worker_handles_it(): void
    {
        $recurring = array_values(self::getContainer()->get(PricingSchedule::class)->getSchedule()->getRecurringMessages());
        self::assertCount(1, $recurring);
        $messages = iterator_to_array($recurring[0]->getProvider()->getMessages(new MessageContext('pricing', 'id', $recurring[0]->getTrigger(), new \DateTimeImmutable())), false);
        // The transport is %app.async_command_transport%: "sync" in tests, "async" elsewhere.
        self::assertEquals([new RedispatchMessage(new RefreshPrices('yugioh'), 'sync')], $messages);

        // What the worker does with a message of scheduler_pricing: no bus stamp, so the routable bus picks the default bus.
        $envelope = self::getContainer()->get('messenger.routable_message_bus')->dispatch(new Envelope($messages[0]));
        self::assertNotEmpty($envelope->all(HandledStamp::class));
    }

    private function tester(): CommandTester
    {
        \assert(null !== self::$kernel);

        return new CommandTester((new Application(self::$kernel))->find('app:pricing:refresh'));
    }
}

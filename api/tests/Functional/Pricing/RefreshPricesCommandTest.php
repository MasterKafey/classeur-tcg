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
use Symfony\Component\Messenger\Stamp\TransportNamesStamp;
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
        // No followed set here: the product list is not loaded (AdminPricingControllerTest covers the loading).
        self::assertFalse(self::getContainer()->get(MarketProductRepository::class)->exists('yugioh', 990001));
    }

    public function test_a_game_without_pricing_exits_1(): void
    {
        $tester = $this->tester();

        self::assertSame(1, $tester->execute(['game' => 'nope']));
        self::assertStringContainsString('nope', $tester->getDisplay());
    }

    public function test_the_container_schedule_refreshes_every_game_twice_a_day_and_the_worker_handles_it(): void
    {
        $recurring = array_values(self::getContainer()->get(PricingSchedule::class)->getSchedule()->getRecurringMessages());
        self::assertCount(8, $recurring);
        $messages = [];
        foreach ($recurring as $one) {
            $messages[] = iterator_to_array($one->getProvider()->getMessages(new MessageContext('pricing', 'id', $one->getTrigger(), new \DateTimeImmutable())), false)[0];
        }
        // The transport is %app.async_command_transport%: "sync" in tests, "async" elsewhere.
        $expected = [
            new RedispatchMessage(new RefreshPrices('yugioh'), 'sync'), new RedispatchMessage(new RefreshPrices('magic'), 'sync'), new RedispatchMessage(new RefreshPrices('pokemon'), 'sync'), new RedispatchMessage(new RefreshPrices('cyberpunk'), 'sync'),
            new RedispatchMessage(new RefreshPrices('yugioh', skipIfPricedToday: true), 'sync'), new RedispatchMessage(new RefreshPrices('magic', skipIfPricedToday: true), 'sync'), new RedispatchMessage(new RefreshPrices('pokemon', skipIfPricedToday: true), 'sync'), new RedispatchMessage(new RefreshPrices('cyberpunk', skipIfPricedToday: true), 'sync'),
        ];
        self::assertEqualsCanonicalizing($expected, $messages);

        // What the worker does with such a message, without the deprecated RedispatchMessageHandler: the wrapped
        // command is sent to the named transport, which is the synchronous one here.
        $message = $messages[0];
        self::assertInstanceOf(RedispatchMessage::class, $message);
        $envelope = self::getContainer()->get('messenger.default_bus')->dispatch(new Envelope($message->envelope, [new TransportNamesStamp($message->transportNames)]));
        self::assertNotEmpty($envelope->all(HandledStamp::class));
    }

    private function tester(): CommandTester
    {
        \assert(null !== self::$kernel);

        return new CommandTester((new Application(self::$kernel))->find('app:pricing:refresh'));
    }
}

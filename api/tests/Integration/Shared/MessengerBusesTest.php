<?php

declare(strict_types=1);

namespace App\Tests\Integration\Shared;

use App\Shared\Application\CommandBus;
use App\Shared\Application\EventPublisher;
use App\Shared\Application\QueryBus;
use App\Shared\Domain\Clock;
use App\Shared\Domain\DomainEvent;
use App\Shared\Infrastructure\Messenger\MessengerCommandBus;
use App\Shared\Infrastructure\Messenger\MessengerEventPublisher;
use App\Shared\Infrastructure\Messenger\MessengerQueryBus;
use App\Shared\Infrastructure\SystemClock;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Messenger\Handler\HandlersLocator;
use Symfony\Component\Messenger\MessageBus;
use Symfony\Component\Messenger\Middleware\HandleMessageMiddleware;

final class MessengerBusesTest extends KernelTestCase
{
    /**
     * @param class-string $port
     * @param class-string $implementation
     */
    #[DataProvider('wiring')]
    public function test_shared_ports_are_wired_to_their_implementations(string $port, string $implementation): void
    {
        self::assertSame($implementation, self::getContainer()->get($port)::class);
    }

    /**
     * @return iterable<string, array{class-string, class-string}>
     */
    public static function wiring(): iterable
    {
        yield 'commands' => [CommandBus::class, MessengerCommandBus::class];
        yield 'queries' => [QueryBus::class, MessengerQueryBus::class];
        yield 'events' => [EventPublisher::class, MessengerEventPublisher::class];
        yield 'clock' => [Clock::class, SystemClock::class];
    }

    public function test_publishing_events_without_handler_is_allowed(): void
    {
        $event = new class implements DomainEvent {
            public function occurredAt(): \DateTimeImmutable
            {
                return new \DateTimeImmutable();
            }
        };

        $publisher = self::getContainer()->get(EventPublisher::class);
        $publisher->publish($event, $event);

        $this->expectNotToPerformAssertions();
    }

    #[DataProvider('buses')]
    public function test_bus_returns_the_handler_result(string $port, string $method): void
    {
        $message = new \stdClass();
        $bus = $this->wire($port, static fn (): string => 'result');

        self::assertSame('result', $bus->$method($message));
    }

    #[DataProvider('buses')]
    public function test_bus_rethrows_the_original_exception(string $port, string $method): void
    {
        $bus = $this->wire($port, static function (): never {
            throw new \LogicException('boom');
        });

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('boom');

        $bus->$method(new \stdClass());
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function buses(): iterable
    {
        yield 'command' => ['command', 'dispatch'];
        yield 'query' => ['query', 'ask'];
    }

    private function wire(string $port, callable $handler): CommandBus|QueryBus
    {
        $messageBus = new MessageBus([
            new HandleMessageMiddleware(new HandlersLocator([\stdClass::class => [$handler]])),
        ]);
        $class = 'command' === $port
            ? MessengerCommandBus::class
            : MessengerQueryBus::class;

        return new $class($messageBus);
    }
}

<?php

declare(strict_types=1);

namespace App\Tests\Integration\Shared;

use App\Shared\Application\CommandBus;
use App\Shared\Application\EventPublisher;
use App\Shared\Application\QueryBus;
use App\Shared\Domain\Clock;
use App\Shared\Domain\DomainEvent;
use App\Shared\Infrastructure\SystemClock;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\Messenger\Handler\HandlersLocator;
use Symfony\Component\Messenger\MessageBus;
use Symfony\Component\Messenger\Middleware\HandleMessageMiddleware;

final class MessengerBusesTest extends KernelTestCase
{
    public function test_shared_ports_are_wired_to_their_implementations(): void
    {
        $container = self::getContainer();

        self::assertInstanceOf(CommandBus::class, $container->get(CommandBus::class));
        self::assertInstanceOf(QueryBus::class, $container->get(QueryBus::class));
        self::assertInstanceOf(EventPublisher::class, $container->get(EventPublisher::class));
        self::assertInstanceOf(SystemClock::class, $container->get(Clock::class));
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
        \assert($publisher instanceof EventPublisher);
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
            ? \App\Shared\Infrastructure\Messenger\MessengerCommandBus::class
            : \App\Shared\Infrastructure\Messenger\MessengerQueryBus::class;

        return new $class($messageBus);
    }
}

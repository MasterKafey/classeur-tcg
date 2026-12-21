<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Infrastructure;

use App\Shared\Domain\DomainEvent;
use App\Shared\Infrastructure\Messenger\MessengerEventPublisher;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Exception\HandlerFailedException;
use Symfony\Component\Messenger\MessageBusInterface;

final class MessengerEventPublisherTest extends TestCase
{
    public function test_the_exception_of_a_failing_subscriber_is_rethrown_unwrapped(): void
    {
        $original = new \DomainException('the subscriber failed');
        $bus = new class($original) implements MessageBusInterface {
            public function __construct(private readonly \Throwable $error)
            {
            }

            public function dispatch(object $message, array $stamps = []): Envelope
            {
                throw new HandlerFailedException(new Envelope($message), [$this->error]);
            }
        };

        try {
            (new MessengerEventPublisher($bus))->publish(self::event());
            self::fail('expected the original exception');
        } catch (\DomainException $error) {
            self::assertSame($original, $error);
        }
    }

    public function test_events_are_dispatched_in_order(): void
    {
        $bus = new class implements MessageBusInterface {
            /** @var list<object> */
            public array $dispatched = [];

            public function dispatch(object $message, array $stamps = []): Envelope
            {
                $this->dispatched[] = $message;

                return new Envelope($message);
            }
        };
        $first = self::event();
        $second = self::event();

        (new MessengerEventPublisher($bus))->publish($first, $second);

        self::assertSame([$first, $second], $bus->dispatched);
    }

    private static function event(): DomainEvent
    {
        return new class implements DomainEvent {
            public function occurredAt(): \DateTimeImmutable
            {
                return new \DateTimeImmutable('2026-01-01 10:00:00+00:00');
            }
        };
    }
}

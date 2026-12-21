<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Messenger;

use App\Shared\Application\EventPublisher;
use App\Shared\Domain\DomainEvent;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Messenger\Exception\HandlerFailedException;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * Integration events with subscribers are routed to the asynchronous transport (messenger.yaml): publishing only
 * queues them, and a failing subscriber is retried by the worker. An event handled inline (no routing) that fails
 * surfaces its own exception, not Messenger's wrapper.
 */
final readonly class MessengerEventPublisher implements EventPublisher
{
    public function __construct(#[Autowire(service: 'event.bus')] private MessageBusInterface $eventBus)
    {
    }

    public function publish(DomainEvent ...$events): void
    {
        foreach ($events as $event) {
            try {
                $this->eventBus->dispatch($event);
            } catch (HandlerFailedException $failure) {
                throw array_values($failure->getWrappedExceptions())[0] ?? $failure;
            }
        }
    }
}

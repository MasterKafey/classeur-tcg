<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Messenger;

use Symfony\Component\Messenger\Exception\HandlerFailedException;
use Symfony\Component\Messenger\HandleTrait;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * Sends a message through a synchronous bus and returns the handler's result.
 * Exceptions thrown by the handler are re-thrown as is, not wrapped by Messenger.
 */
abstract class SynchronousBus
{
    use HandleTrait;

    public function __construct(MessageBusInterface $messageBus)
    {
        $this->messageBus = $messageBus;
    }

    protected function handleSynchronously(object $message): mixed
    {
        try {
            return $this->handle($message);
        } catch (HandlerFailedException $failure) {
            throw array_values($failure->getWrappedExceptions())[0] ?? $failure;
        }
    }
}

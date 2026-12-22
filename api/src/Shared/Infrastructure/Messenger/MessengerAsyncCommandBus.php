<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Messenger;

use App\Shared\Application\AsyncCommandBus;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\TransportNamesStamp;

final readonly class MessengerAsyncCommandBus implements AsyncCommandBus
{
    public function __construct(
        #[Autowire(service: 'command.bus')]
        private MessageBusInterface $messageBus,
        #[Autowire('%app.async_command_transport%')]
        private string $transport,
    ) {
    }

    public function dispatchAsync(object $command): void
    {
        $this->messageBus->dispatch(new Envelope($command, [new TransportNamesStamp([$this->transport])]));
    }
}

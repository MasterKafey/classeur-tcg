<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Messenger;

use App\Shared\Application\CommandBus;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Messenger\MessageBusInterface;

final class MessengerCommandBus extends SynchronousBus implements CommandBus
{
    public function __construct(#[Autowire(service: 'command.bus')] MessageBusInterface $messageBus)
    {
        parent::__construct($messageBus);
    }

    public function dispatch(object $command): mixed
    {
        return $this->handleSynchronously($command);
    }
}

<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Messenger;

use App\Shared\Application\QueryBus;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Messenger\MessageBusInterface;

final class MessengerQueryBus extends SynchronousBus implements QueryBus
{
    public function __construct(#[Autowire(service: 'query.bus')] MessageBusInterface $messageBus)
    {
        parent::__construct($messageBus);
    }

    public function ask(object $query): mixed
    {
        return $this->handleSynchronously($query);
    }
}

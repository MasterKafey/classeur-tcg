<?php

declare(strict_types=1);

namespace App\Shared\Domain;

abstract class AggregateRoot
{
    /** @var list<DomainEvent> */
    private array $events = [];

    /**
     * @return list<DomainEvent>
     */
    public function pullEvents(): array
    {
        $events = $this->events;
        $this->events = [];

        return $events;
    }

    protected function record(DomainEvent $event): void
    {
        $this->events[] = $event;
    }
}

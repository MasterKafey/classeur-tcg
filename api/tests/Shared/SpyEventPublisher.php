<?php

declare(strict_types=1);

namespace App\Tests\Shared;

use App\Shared\Application\EventPublisher;
use App\Shared\Domain\DomainEvent;

final class SpyEventPublisher implements EventPublisher
{
    /** @var list<DomainEvent> */
    public array $published = [];

    public function publish(DomainEvent ...$events): void
    {
        array_push($this->published, ...$events);
    }
}

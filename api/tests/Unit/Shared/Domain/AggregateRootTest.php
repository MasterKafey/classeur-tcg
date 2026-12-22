<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Domain;

use App\Shared\Domain\AggregateRoot;
use App\Shared\Domain\DomainEvent;
use PHPUnit\Framework\TestCase;

final class AggregateRootTest extends TestCase
{
    public function test_pull_events_returns_recorded_events_once(): void
    {
        $first = $this->event();
        $second = $this->event();
        $aggregate = new class($first, $second) extends AggregateRoot {
            public function __construct(DomainEvent $first, DomainEvent $second)
            {
                $this->record($first);
                $this->record($second);
            }
        };

        self::assertSame([$first, $second], $aggregate->pullEvents());
        self::assertSame([], $aggregate->pullEvents());
    }

    public function test_a_new_aggregate_has_no_events(): void
    {
        $aggregate = new class extends AggregateRoot {};

        self::assertSame([], $aggregate->pullEvents());
    }

    private function event(): DomainEvent
    {
        return new class implements DomainEvent {
            public function occurredAt(): \DateTimeImmutable
            {
                return new \DateTimeImmutable('2026-01-01');
            }
        };
    }
}

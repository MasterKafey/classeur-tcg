<?php

declare(strict_types=1);

namespace App\Tests\Shared;

use App\Shared\Domain\Clock;

final class FrozenClock implements Clock
{
    private \DateTimeImmutable $now;

    public function __construct(string $at = '2026-01-01 00:00:00')
    {
        $this->now = new \DateTimeImmutable($at);
    }

    public function now(): \DateTimeImmutable
    {
        return $this->now;
    }

    public function advance(string $modifier): void
    {
        $this->now = $this->now->modify($modifier);
    }
}

<?php

declare(strict_types=1);

namespace App\Tests\Shared\Http;

use App\Shared\Infrastructure\Http\Sleeper;
use App\Tests\Shared\FrozenClock;

/** Records the waits and moves the frozen clock forward, as a real sleep would. */
final class RecordingSleeper implements Sleeper
{
    /** @var list<int> microseconds, in order */
    public array $sleeps = [];

    public function __construct(private readonly FrozenClock $clock)
    {
    }

    public function sleep(int $microseconds): void
    {
        $this->sleeps[] = $microseconds;
        $this->clock->advance(\sprintf('+%d microseconds', $microseconds));
    }
}

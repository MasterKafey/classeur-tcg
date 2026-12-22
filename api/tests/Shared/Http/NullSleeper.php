<?php

declare(strict_types=1);

namespace App\Tests\Shared\Http;

use App\Shared\Infrastructure\Http\Sleeper;

/** Never waits: the test kernel must not spend real time on the pace of the HTTP clients. */
final class NullSleeper implements Sleeper
{
    public function sleep(int $microseconds): void
    {
    }
}

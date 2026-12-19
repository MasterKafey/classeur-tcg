<?php

declare(strict_types=1);

namespace App\Catalog\Infrastructure\Http;

final class SystemSleeper implements Sleeper
{
    public function sleep(int $microseconds): void
    {
        if ($microseconds > 0) {
            usleep($microseconds);
        }
    }
}

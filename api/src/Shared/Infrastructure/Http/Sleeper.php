<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Http;

/** Pauses the current process (a fake one in tests). */
interface Sleeper
{
    public function sleep(int $microseconds): void;
}

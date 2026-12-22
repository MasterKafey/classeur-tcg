<?php

declare(strict_types=1);

namespace App\Tests\Identity;

use App\Identity\Domain\Event\UserDeleted;

/**
 * Subscriber of UserDeleted registered in the test environment only: idle unless a test arms it, it then fails
 * the given number of times before succeeding (a subscriber with a passing outage).
 */
final class FlakyUserDeletedSubscriber
{
    public static int $failuresLeft = 0;

    public static int $calls = 0;

    public static function reset(): void
    {
        self::$failuresLeft = 0;
        self::$calls = 0;
    }

    public function __invoke(UserDeleted $event): void
    {
        ++self::$calls;
        if (self::$failuresLeft > 0) {
            --self::$failuresLeft;

            throw new \RuntimeException('Subscriber temporarily unavailable.');
        }
    }
}

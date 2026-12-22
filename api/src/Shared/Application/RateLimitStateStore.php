<?php

declare(strict_types=1);

namespace App\Shared\Application;

/**
 * Where the rate limiters keep their state (shared by every context and every instance).
 */
interface RateLimitStateStore
{
    /**
     * Deletes the expired states. They hold the limiter keys in clear (e-mail addresses, IP addresses), and the store
     * deletes an expired one only when the same key is read again.
     */
    public function pruneExpired(): void;
}

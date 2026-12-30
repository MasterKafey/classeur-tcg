<?php

declare(strict_types=1);

namespace App\Catalog\Infrastructure\Quota;

use App\Catalog\Application\Port\OnDemandAdditionQuota;
use Symfony\Component\RateLimiter\Exception\RateLimitExceededException;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;

/**
 * The yugipedia_add_global limiter (YUGIPEDIA_ADD_DAILY_LIMIT per day), one key for everyone.
 */
final readonly class RateLimiterOnDemandAdditionQuota implements OnDemandAdditionQuota
{
    public function __construct(private RateLimiterFactoryInterface $yugipediaAddGlobalLimiter)
    {
    }

    /**
     * @throws RateLimitExceededException
     */
    public function claim(): void
    {
        $this->yugipediaAddGlobalLimiter->create('all')->consume()->ensureAccepted();
    }
}

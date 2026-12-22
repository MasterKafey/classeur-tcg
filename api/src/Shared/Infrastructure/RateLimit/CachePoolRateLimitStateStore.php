<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\RateLimit;

use App\Shared\Application\RateLimitStateStore;
use Symfony\Component\Cache\PruneableInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * The limiters' pool (cache.rate_limiter, table "cache_items", see cache.yaml).
 */
final readonly class CachePoolRateLimitStateStore implements RateLimitStateStore
{
    public function __construct(
        #[Autowire(service: 'cache.rate_limiter')]
        private PruneableInterface $pool,
    ) {
    }

    public function pruneExpired(): void
    {
        $this->pool->prune();
    }
}

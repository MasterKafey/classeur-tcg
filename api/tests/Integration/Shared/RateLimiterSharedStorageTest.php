<?php

declare(strict_types=1);

namespace App\Tests\Integration\Shared;

use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Cache\Adapter\DoctrineDbalAdapter;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\RateLimiter\Storage\CacheStorage;

/**
 * Several instances of the application behind a load balancer: a limiter counts the attempts of every instance,
 * because its state lives in PostgreSQL (pool cache.rate_limiter, table cache_items), not in a local cache.
 */
final class RateLimiterSharedStorageTest extends KernelTestCase
{
    public function test_two_instances_share_the_login_counter(): void
    {
        $container = self::getContainer();
        $connection = $container->get(Connection::class);
        $pool = $container->get('cache.rate_limiter');
        self::assertSame(DoctrineDbalAdapter::class, $pool::class);
        $pool->clear();
        self::assertSame(0, $this->storedItems($connection));
        $locks = $container->get(LockFactory::class);

        // The values of security.yaml (login_throttling): 5 attempts per 15 minutes, fixed window.
        $config = ['id' => '_login_local_main', 'policy' => 'fixed_window', 'limit' => 5, 'interval' => '15 minutes'];
        // One factory per "instance", each with its own storage object: only the database is common.
        $first = new RateLimiterFactory($config, new CacheStorage($pool), $locks);
        $second = new RateLimiterFactory($config, new CacheStorage($pool), $locks);

        for ($attempt = 1; $attempt <= 5; ++$attempt) {
            self::assertTrue($first->create('jean@exemple.fr-203.0.113.7')->consume()->isAccepted(), 'attempt '.$attempt);
        }

        self::assertFalse($second->create('jean@exemple.fr-203.0.113.7')->consume()->isAccepted());
        // Another key keeps its own budget.
        self::assertTrue($second->create('autre@exemple.fr-203.0.113.7')->consume()->isAccepted());

        // The counters are rows of the database, not entries of a local cache.
        self::assertGreaterThan(0, $this->storedItems($connection));
    }

    private function storedItems(Connection $connection): int
    {
        $count = $connection->fetchOne('SELECT COUNT(*) FROM cache_items');
        self::assertIsNumeric($count);

        return (int) $count;
    }
}

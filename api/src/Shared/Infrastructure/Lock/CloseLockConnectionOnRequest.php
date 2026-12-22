<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Lock;

use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Lock\Store\DoctrineDbalPostgreSqlStore;

/**
 * The advisory locks (LOCK_DSN, see lock.yaml) live on a connection of their own, which a FrankenPHP worker would keep
 * from one request to the next: after a restart of PostgreSQL, the first lock of each thread failed (500).
 *
 * Each main request starts by closing it (the store keeps it while a lock is held on it), and the next lock opens a
 * new one: one connection per request that takes a lock (the rate-limited endpoints). Not a kernel.reset service: the
 * services resetter skips the services nobody has instantiated, and nothing else asks for this one. The Messenger
 * worker is left alone: its schedule lock keeps the connection for its whole life, and a lost connection stops it
 * (restart: unless-stopped). A store built on an existing connection (tests: the default connection) never closes it.
 */
#[AsEventListener(event: KernelEvents::REQUEST, priority: 256)]
final readonly class CloseLockConnectionOnRequest
{
    /**
     * @param iterable<object> $stores
     */
    public function __construct(
        #[AutowireIterator('lock.store')]
        private iterable $stores,
    ) {
    }

    public function __invoke(RequestEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        foreach ($this->stores as $store) {
            if ($store instanceof DoctrineDbalPostgreSqlStore) {
                $store->close();
            }
        }
    }
}

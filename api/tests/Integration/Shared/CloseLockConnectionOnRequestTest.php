<?php

declare(strict_types=1);

namespace App\Tests\Integration\Shared;

use App\Shared\Infrastructure\Lock\CloseLockConnectionOnRequest;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Lock\Key;
use Symfony\Component\Lock\Store\DoctrineDbalPostgreSqlStore;

/**
 * The advisory locks of LOCK_DSN live on a connection of their own, which a FrankenPHP worker keeps from one request
 * to the next: after a restart of PostgreSQL, the first lock of each thread failed (500). Each main request now starts
 * by closing it, unless a lock is held on it, so the next lock opens a fresh connection.
 */
final class CloseLockConnectionOnRequestTest extends KernelTestCase
{
    public function test_the_lock_connection_is_closed_at_the_start_of_a_request(): void
    {
        $store = $this->storeOnItsOwnConnection();
        $key = new Key('close_lock_connection_test');
        $store->save($key);
        $store->delete($key);
        self::assertTrue($this->connectionOf($store)->isConnected());

        (new CloseLockConnectionOnRequest([$store]))($this->requestEvent(HttpKernelInterface::MAIN_REQUEST));

        self::assertFalse($this->connectionOf($store)->isConnected());
        // The next lock opens a new connection.
        $store->save($key);
        self::assertTrue($store->exists($key));
        $store->delete($key);
    }

    public function test_a_sub_request_or_a_connection_holding_a_lock_keeps_it(): void
    {
        $store = $this->storeOnItsOwnConnection();
        $key = new Key('close_lock_connection_test_held');
        $store->save($key);
        $listener = new CloseLockConnectionOnRequest([$store]);

        try {
            $listener($this->requestEvent(HttpKernelInterface::SUB_REQUEST));
            $store->delete($key);
            self::assertTrue($this->connectionOf($store)->isConnected());

            $store->save($key);
            $listener($this->requestEvent(HttpKernelInterface::MAIN_REQUEST));
            self::assertTrue($this->connectionOf($store)->isConnected());
            self::assertTrue($store->exists($key));
        } finally {
            $store->delete($key);
        }
    }

    public function test_it_listens_to_the_requests_with_the_lock_store_of_the_application(): void
    {
        $dispatcher = self::getContainer()->get('event_dispatcher');

        $listeners = array_values(array_filter(
            array_map(static fn (mixed $listener): mixed => \is_array($listener) ? $listener[0] : $listener, $dispatcher->getListeners(KernelEvents::REQUEST)),
            static fn (mixed $listener): bool => $listener instanceof CloseLockConnectionOnRequest,
        ));
        self::assertCount(1, $listeners);
        $stores = (new \ReflectionProperty(CloseLockConnectionOnRequest::class, 'stores'))->getValue($listeners[0]);
        self::assertIsIterable($stores);
        $stores = iterator_to_array($stores, false);
        self::assertCount(1, $stores);
        self::assertContainsOnlyInstancesOf(DoctrineDbalPostgreSqlStore::class, $stores);
    }

    private function requestEvent(int $type): RequestEvent
    {
        $kernel = self::$kernel;
        self::assertNotNull($kernel);

        return new RequestEvent($kernel, Request::create('/api/health'), $type);
    }

    private function storeOnItsOwnConnection(): DoctrineDbalPostgreSqlStore
    {
        $connection = self::getContainer()->get('doctrine.dbal.default_connection');
        $params = $connection->getParams();
        self::assertIsString($params['dbname'] ?? null);

        return new DoctrineDbalPostgreSqlStore(\sprintf(
            'postgresql+advisory://%s:%s@%s:%d/%s',
            rawurlencode((string) ($params['user'] ?? '')),
            rawurlencode((string) ($params['password'] ?? '')),
            $params['host'] ?? 'localhost',
            $params['port'] ?? 5432,
            $params['dbname'],
        ));
    }

    private function connectionOf(DoctrineDbalPostgreSqlStore $store): Connection
    {
        $connection = (new \ReflectionProperty($store, 'conn'))->getValue($store);
        \assert($connection instanceof Connection);

        return $connection;
    }
}

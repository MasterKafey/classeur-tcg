<?php

declare(strict_types=1);

namespace App\Tests\Shared;

use Doctrine\Common\EventManager;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\AbstractManagerRegistry;

/**
 * A registry around a second EntityManager on the same connection as the application's: it has its own identity
 * map, as another request would, so that two decisions read the same row independently (concurrency tests).
 */
final class SecondEntityManagerRegistry extends AbstractManagerRegistry
{
    private EntityManagerInterface $entityManager;

    public function __construct(private readonly EntityManagerInterface $model)
    {
        parent::__construct('second', ['default' => 'connection'], ['default' => 'manager'], 'default', 'default');
        $this->entityManager = $this->create();
    }

    #[\Override]
    protected function getService(string $name): object
    {
        return 'connection' === $name ? $this->entityManager->getConnection() : $this->entityManager;
    }

    #[\Override]
    protected function resetService(string $name): void
    {
        if ('manager' === $name) {
            $this->entityManager = $this->create();
        }
    }

    private function create(): EntityManagerInterface
    {
        $events = $this->model->getEventManager();
        \assert($events instanceof EventManager);

        return new EntityManager($this->model->getConnection(), $this->model->getConfiguration(), $events);
    }
}

<?php

declare(strict_types=1);

namespace App\Tests\Unit\Catalog\Persistence;

use App\Catalog\Domain\Port\SetDemandRepository;
use App\Catalog\Domain\Port\SetRepository;
use App\Tests\Catalog\InMemory\InMemorySetDemandRepository;
use App\Tests\Catalog\InMemory\InMemorySetDemandStore;
use App\Tests\Catalog\InMemory\InMemorySetRepository;
use App\Tests\Contract\Catalog\SetRepositoryContract;
use PHPUnit\Framework\TestCase;

final class InMemorySetRepositoryTest extends TestCase
{
    use SetRepositoryContract;

    private InMemorySetRepository $repository;
    private InMemorySetDemandRepository $demands;

    protected function setUp(): void
    {
        $store = new InMemorySetDemandStore();
        $this->repository = new InMemorySetRepository($store);
        $this->demands = new InMemorySetDemandRepository($store);
    }

    protected function setRepository(): SetRepository
    {
        return $this->repository;
    }

    protected function demandRepository(): SetDemandRepository
    {
        return $this->demands;
    }
}

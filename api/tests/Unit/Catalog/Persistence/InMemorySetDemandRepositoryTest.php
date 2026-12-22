<?php

declare(strict_types=1);

namespace App\Tests\Unit\Catalog\Persistence;

use App\Catalog\Domain\Port\SetDemandRepository;
use App\Tests\Catalog\InMemory\InMemorySetDemandRepository;
use App\Tests\Contract\Catalog\SetDemandRepositoryContract;
use PHPUnit\Framework\TestCase;

final class InMemorySetDemandRepositoryTest extends TestCase
{
    use SetDemandRepositoryContract;

    protected function demandRepository(): SetDemandRepository
    {
        return new InMemorySetDemandRepository();
    }
}

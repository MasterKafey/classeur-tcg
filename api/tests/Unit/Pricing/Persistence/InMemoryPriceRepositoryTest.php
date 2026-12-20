<?php

declare(strict_types=1);

namespace App\Tests\Unit\Pricing\Persistence;

use App\Pricing\Domain\Port\PriceRepository;
use App\Tests\Contract\Pricing\PriceRepositoryContract;
use App\Tests\Pricing\InMemory\InMemoryPriceRepository;
use PHPUnit\Framework\TestCase;

final class InMemoryPriceRepositoryTest extends TestCase
{
    use PriceRepositoryContract;

    protected function prices(): PriceRepository
    {
        return new InMemoryPriceRepository();
    }
}

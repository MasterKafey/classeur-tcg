<?php

declare(strict_types=1);

namespace App\Tests\Unit\Pricing\Persistence;

use App\Pricing\Domain\Port\PriceMappingRepository;
use App\Tests\Contract\Pricing\PriceMappingRepositoryContract;
use App\Tests\Pricing\InMemory\InMemoryPriceMappingRepository;
use PHPUnit\Framework\TestCase;

final class InMemoryPriceMappingRepositoryTest extends TestCase
{
    use PriceMappingRepositoryContract;

    protected function mappings(): PriceMappingRepository
    {
        return new InMemoryPriceMappingRepository();
    }
}

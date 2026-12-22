<?php

declare(strict_types=1);

namespace App\Tests\Unit\Pricing\Persistence;

use App\Pricing\Domain\Port\MarketProductRepository;
use App\Tests\Contract\Pricing\MarketProductRepositoryContract;
use App\Tests\Pricing\InMemory\InMemoryMarketProductRepository;
use PHPUnit\Framework\TestCase;

final class InMemoryMarketProductRepositoryTest extends TestCase
{
    use MarketProductRepositoryContract;

    protected function products(): MarketProductRepository
    {
        return new InMemoryMarketProductRepository();
    }
}

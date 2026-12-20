<?php

declare(strict_types=1);

namespace App\Tests\Unit\Pricing\Persistence;

use App\Pricing\Domain\Port\PricingStateRepository;
use App\Tests\Contract\Pricing\PricingStateRepositoryContract;
use App\Tests\Pricing\InMemory\InMemoryPricingStateRepository;
use PHPUnit\Framework\TestCase;

final class InMemoryPricingStateRepositoryTest extends TestCase
{
    use PricingStateRepositoryContract;

    protected function state(): PricingStateRepository
    {
        return new InMemoryPricingStateRepository();
    }
}

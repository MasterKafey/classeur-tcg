<?php

declare(strict_types=1);

namespace App\Tests\Integration\Pricing;

use App\Pricing\Domain\Port\PricingStateRepository;
use App\Tests\Contract\Pricing\PricingStateRepositoryContract;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class DbalPricingStateRepositoryTest extends KernelTestCase
{
    use PricingStateRepositoryContract;

    protected function state(): PricingStateRepository
    {
        return self::getContainer()->get(PricingStateRepository::class);
    }
}

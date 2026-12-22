<?php

declare(strict_types=1);

namespace App\Tests\Integration\Pricing;

use App\Pricing\Domain\Port\PriceMappingRepository;
use App\Tests\Contract\Pricing\PriceMappingRepositoryContract;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class DbalPriceMappingRepositoryTest extends KernelTestCase
{
    use PriceMappingRepositoryContract;

    protected function mappings(): PriceMappingRepository
    {
        return self::getContainer()->get(PriceMappingRepository::class);
    }
}

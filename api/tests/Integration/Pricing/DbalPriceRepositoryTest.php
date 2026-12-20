<?php

declare(strict_types=1);

namespace App\Tests\Integration\Pricing;

use App\Pricing\Domain\Port\PriceRepository;
use App\Tests\Contract\Pricing\PriceRepositoryContract;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class DbalPriceRepositoryTest extends KernelTestCase
{
    use PriceRepositoryContract;

    protected function prices(): PriceRepository
    {
        return self::getContainer()->get(PriceRepository::class);
    }
}

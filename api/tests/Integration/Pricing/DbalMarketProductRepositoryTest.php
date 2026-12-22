<?php

declare(strict_types=1);

namespace App\Tests\Integration\Pricing;

use App\Pricing\Domain\Port\MarketProductRepository;
use App\Tests\Contract\Pricing\MarketProductRepositoryContract;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class DbalMarketProductRepositoryTest extends KernelTestCase
{
    use MarketProductRepositoryContract;

    protected function products(): MarketProductRepository
    {
        return self::getContainer()->get(MarketProductRepository::class);
    }
}

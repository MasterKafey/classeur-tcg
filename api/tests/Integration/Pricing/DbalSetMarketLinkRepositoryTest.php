<?php

declare(strict_types=1);

namespace App\Tests\Integration\Pricing;

use App\Pricing\Domain\Port\SetMarketLinkRepository;
use App\Tests\Contract\Pricing\SetMarketLinkRepositoryContract;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class DbalSetMarketLinkRepositoryTest extends KernelTestCase
{
    use SetMarketLinkRepositoryContract;

    protected function links(): SetMarketLinkRepository
    {
        return self::getContainer()->get(SetMarketLinkRepository::class);
    }
}

<?php

declare(strict_types=1);

namespace App\Tests\Integration\Catalog;

use App\Catalog\Domain\Port\SetDemandRepository;
use App\Tests\Contract\Catalog\SetDemandRepositoryContract;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class DoctrineSetDemandRepositoryTest extends KernelTestCase
{
    use SetDemandRepositoryContract;

    protected function demandRepository(): SetDemandRepository
    {
        return self::getContainer()->get(SetDemandRepository::class);
    }
}

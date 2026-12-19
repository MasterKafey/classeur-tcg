<?php

declare(strict_types=1);

namespace App\Tests\Integration\Catalog;

use App\Catalog\Domain\Port\SetDemandRepository;
use App\Catalog\Domain\Port\SetRepository;
use App\Tests\Contract\Catalog\SetRepositoryContract;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class DoctrineSetRepositoryTest extends KernelTestCase
{
    use SetRepositoryContract;

    protected function setRepository(): SetRepository
    {
        return self::getContainer()->get(SetRepository::class);
    }

    protected function demandRepository(): SetDemandRepository
    {
        return self::getContainer()->get(SetDemandRepository::class);
    }

    protected function forgetLoadedSets(): void
    {
        self::getContainer()->get('doctrine')->getManager()->clear();
    }
}

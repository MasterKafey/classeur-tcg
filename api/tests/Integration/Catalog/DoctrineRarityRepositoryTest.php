<?php

declare(strict_types=1);

namespace App\Tests\Integration\Catalog;

use App\Catalog\Domain\Port\RarityRepository;
use App\Tests\Contract\Catalog\RarityRepositoryContract;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class DoctrineRarityRepositoryTest extends KernelTestCase
{
    use RarityRepositoryContract;

    protected function rarityRepository(): RarityRepository
    {
        return self::getContainer()->get(RarityRepository::class);
    }
}

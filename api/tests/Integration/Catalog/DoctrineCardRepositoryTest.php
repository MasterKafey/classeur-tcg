<?php

declare(strict_types=1);

namespace App\Tests\Integration\Catalog;

use App\Catalog\Domain\Port\CardRepository;
use App\Tests\Contract\Catalog\CardRepositoryContract;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class DoctrineCardRepositoryTest extends KernelTestCase
{
    use CardRepositoryContract;

    protected function cardRepository(): CardRepository
    {
        return self::getContainer()->get(CardRepository::class);
    }

    protected function forgetLoadedCards(): void
    {
        self::getContainer()->get('doctrine')->getManager()->clear();
    }
}

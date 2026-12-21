<?php

declare(strict_types=1);

namespace App\Tests\Integration\Catalog;

use App\Catalog\Domain\Port\NameCorrectionRepository;
use App\Tests\Contract\Catalog\NameCorrectionRepositoryContract;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class DoctrineNameCorrectionRepositoryTest extends KernelTestCase
{
    use NameCorrectionRepositoryContract;

    protected function correctionRepository(): NameCorrectionRepository
    {
        return self::getContainer()->get(NameCorrectionRepository::class);
    }

    protected function detach(): void
    {
        self::getContainer()->get('doctrine')->getManager()->clear();
    }
}

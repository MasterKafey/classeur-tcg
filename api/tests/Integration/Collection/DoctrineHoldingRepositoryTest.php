<?php

declare(strict_types=1);

namespace App\Tests\Integration\Collection;

use App\Collection\Domain\Port\HoldingRepository;
use App\Tests\Contract\Collection\HoldingRepositoryContract;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class DoctrineHoldingRepositoryTest extends KernelTestCase
{
    use HoldingRepositoryContract;

    protected function holdings(): HoldingRepository
    {
        return self::getContainer()->get(HoldingRepository::class);
    }
}

<?php

declare(strict_types=1);

namespace App\Tests\Integration\Collection;

use App\Collection\Domain\Port\BatchRepository;
use App\Tests\Contract\Collection\BatchRepositoryContract;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class DoctrineBatchRepositoryTest extends KernelTestCase
{
    use BatchRepositoryContract;

    protected function batches(): BatchRepository
    {
        return self::getContainer()->get(BatchRepository::class);
    }
}

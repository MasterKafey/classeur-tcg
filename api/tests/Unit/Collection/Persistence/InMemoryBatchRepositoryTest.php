<?php

declare(strict_types=1);

namespace App\Tests\Unit\Collection\Persistence;

use App\Collection\Domain\Port\BatchRepository;
use App\Tests\Collection\InMemory\InMemoryBatchRepository;
use App\Tests\Contract\Collection\BatchRepositoryContract;
use PHPUnit\Framework\TestCase;

final class InMemoryBatchRepositoryTest extends TestCase
{
    use BatchRepositoryContract;

    protected function batches(): BatchRepository
    {
        return new InMemoryBatchRepository();
    }
}

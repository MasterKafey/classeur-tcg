<?php

declare(strict_types=1);

namespace App\Tests\Unit\Collection\Persistence;

use App\Collection\Domain\Port\HoldingRepository;
use App\Tests\Collection\InMemory\InMemoryHoldingRepository;
use App\Tests\Contract\Collection\HoldingRepositoryContract;
use PHPUnit\Framework\TestCase;

final class InMemoryHoldingRepositoryTest extends TestCase
{
    use HoldingRepositoryContract;

    protected function holdings(): HoldingRepository
    {
        return new InMemoryHoldingRepository();
    }
}

<?php

declare(strict_types=1);

namespace App\Tests\Unit\Catalog\Persistence;

use App\Catalog\Domain\Port\RarityRepository;
use App\Tests\Catalog\InMemory\InMemoryRarityRepository;
use App\Tests\Contract\Catalog\RarityRepositoryContract;
use PHPUnit\Framework\TestCase;

final class InMemoryRarityRepositoryTest extends TestCase
{
    use RarityRepositoryContract;

    private InMemoryRarityRepository $repository;

    protected function setUp(): void
    {
        $this->repository = new InMemoryRarityRepository();
    }

    protected function rarityRepository(): RarityRepository
    {
        return $this->repository;
    }
}

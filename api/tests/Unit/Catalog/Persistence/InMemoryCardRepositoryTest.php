<?php

declare(strict_types=1);

namespace App\Tests\Unit\Catalog\Persistence;

use App\Catalog\Domain\Port\CardRepository;
use App\Tests\Catalog\InMemory\InMemoryCardRepository;
use App\Tests\Contract\Catalog\CardRepositoryContract;
use PHPUnit\Framework\TestCase;

final class InMemoryCardRepositoryTest extends TestCase
{
    use CardRepositoryContract;

    private InMemoryCardRepository $repository;

    protected function setUp(): void
    {
        $this->repository = new InMemoryCardRepository();
    }

    protected function cardRepository(): CardRepository
    {
        return $this->repository;
    }
}

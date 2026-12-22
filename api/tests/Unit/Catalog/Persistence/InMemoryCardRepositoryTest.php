<?php

declare(strict_types=1);

namespace App\Tests\Unit\Catalog\Persistence;

use App\Catalog\Domain\GameCode;
use App\Catalog\Domain\Port\CardRepository;
use App\Catalog\Domain\Set;
use App\Tests\Catalog\InMemory\InMemoryCardRepository;
use App\Tests\Catalog\InMemory\InMemoryRarityRepository;
use App\Tests\Catalog\InMemory\InMemorySetRepository;
use App\Tests\Contract\Catalog\CardRepositoryContract;
use PHPUnit\Framework\TestCase;

final class InMemoryCardRepositoryTest extends TestCase
{
    use CardRepositoryContract;

    private InMemoryCardRepository $repository;
    private InMemorySetRepository $sets;
    private InMemoryRarityRepository $rarities;

    protected function setUp(): void
    {
        $this->sets = new InMemorySetRepository();
        $this->rarities = new InMemoryRarityRepository();
        $this->repository = new InMemoryCardRepository($this->sets, $this->rarities);
    }

    protected function cardRepository(): CardRepository
    {
        return $this->repository;
    }

    protected function seedSet(Set $set): void
    {
        $this->sets->save($set);
    }

    protected function seedRarities(GameCode $game, array $rarities): void
    {
        $this->rarities->upsertAll($game, $rarities);
    }
}

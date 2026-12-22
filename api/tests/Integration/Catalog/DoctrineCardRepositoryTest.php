<?php

declare(strict_types=1);

namespace App\Tests\Integration\Catalog;

use App\Catalog\Domain\GameCode;
use App\Catalog\Domain\Port\CardRepository;
use App\Catalog\Domain\Port\RarityRepository;
use App\Catalog\Domain\Port\SetRepository;
use App\Catalog\Domain\Set;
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

    protected function seedSet(Set $set): void
    {
        self::getContainer()->get(SetRepository::class)->save($set);
    }

    protected function seedRarities(GameCode $game, array $rarities): void
    {
        self::getContainer()->get(RarityRepository::class)->upsertAll($game, $rarities);
    }
}

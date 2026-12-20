<?php

declare(strict_types=1);

namespace App\Tests\LegacyImport\InMemory;

use App\LegacyImport\Application\Port\LegacyCard;
use App\LegacyImport\Application\Port\LegacyHolding;
use App\LegacyImport\Application\Port\LegacyPrice;
use App\LegacyImport\Application\Port\LegacySet;
use App\LegacyImport\Application\Port\LegacySource;

/**
 * The old database in memory, filled by the test (synthetic data only).
 */
final class InMemoryLegacySource implements LegacySource
{
    /** @var list<LegacySet> */
    private array $sets = [];
    /** @var list<LegacyCard> */
    private array $cards = [];
    /** @var array<string, list<LegacyHolding>> by user identifier */
    private array $holdings = [];
    /** @var list<LegacyPrice> */
    private array $prices = [];

    public function addUser(string $identifier): self
    {
        $this->holdings[$identifier] ??= [];

        return $this;
    }

    public function addSet(LegacySet $set): self
    {
        $this->sets[] = $set;

        return $this;
    }

    public function addCard(LegacyCard $card): self
    {
        $this->cards[] = $card;

        return $this;
    }

    public function addHolding(string $user, LegacyHolding $holding): self
    {
        $this->holdings[$user][] = $holding;

        return $this;
    }

    public function addPrice(LegacyPrice $price): self
    {
        $this->prices[] = $price;

        return $this;
    }

    #[\Override]
    public function users(): array
    {
        $users = array_map(strval(...), array_keys($this->holdings));
        sort($users);

        return $users;
    }

    #[\Override]
    public function sets(): array
    {
        return $this->sets;
    }

    #[\Override]
    public function cards(): array
    {
        return $this->cards;
    }

    #[\Override]
    public function holdings(string $legacyUser): array
    {
        return array_values(array_filter(
            $this->holdings[$legacyUser] ?? [],
            static fn (LegacyHolding $holding): bool => $holding->quantity > 0,
        ));
    }

    #[\Override]
    public function prices(): array
    {
        return $this->prices;
    }
}

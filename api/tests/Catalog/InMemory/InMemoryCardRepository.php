<?php

declare(strict_types=1);

namespace App\Tests\Catalog\InMemory;

use App\Catalog\Domain\Card;
use App\Catalog\Domain\Port\CardRepository;
use App\Catalog\Domain\SetId;

final class InMemoryCardRepository implements CardRepository
{
    /** @var array<string, Card> */
    private array $cards = [];

    #[\Override]
    public function save(Card $card): void
    {
        $this->cards[$card->id()->toString()] = $card;
    }

    #[\Override]
    public function ofSet(SetId $setId): array
    {
        $cards = array_values(array_filter($this->cards, static fn (Card $card): bool => $card->setId()->equals($setId)));
        usort($cards, static fn (Card $a, Card $b): int => $a->number() <=> $b->number());

        return $cards;
    }
}

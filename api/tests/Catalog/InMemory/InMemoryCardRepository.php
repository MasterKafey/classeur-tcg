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
        // Same rule as the unique index (set_id, number) of the database.
        foreach ($this->cards as $stored) {
            if ($stored->setId()->equals($card->setId()) && $stored->number() === $card->number() && !$stored->id()->equals($card->id())) {
                throw new \LogicException('A card with this number already exists in the set.');
            }
        }

        $this->cards[$card->id()->toString()] = $card;
    }

    #[\Override]
    public function ofSet(SetId $setId): array
    {
        $cards = array_values(array_filter($this->cards, static fn (Card $card): bool => $card->setId()->equals($setId)));
        usort($cards, static fn (Card $a, Card $b): int => $a->number() <=> $b->number());

        return $cards;
    }

    #[\Override]
    public function setIdsWithMissingImages(array $setIds): array
    {
        $found = [];
        foreach ($setIds as $setId) {
            foreach ($this->cards as $card) {
                if ($card->setId()->equals($setId) && null === $card->imageKey()) {
                    $found[$setId->toString()] = $setId;
                    break;
                }
            }
        }

        return array_values($found);
    }
}

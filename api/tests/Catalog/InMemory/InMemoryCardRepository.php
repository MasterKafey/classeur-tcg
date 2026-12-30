<?php

declare(strict_types=1);

namespace App\Tests\Catalog\InMemory;

use App\Catalog\Domain\Card;
use App\Catalog\Domain\CardId;
use App\Catalog\Domain\Exception\SetNotFound;
use App\Catalog\Domain\Port\CardRepository;
use App\Catalog\Domain\Port\RarityRepository;
use App\Catalog\Domain\Port\SetRepository;
use App\Catalog\Domain\PrintingDetails;
use App\Catalog\Domain\Rarity;
use App\Catalog\Domain\SetId;

final class InMemoryCardRepository implements CardRepository
{
    /** @var array<string, Card> */
    private array $cards = [];

    /** The sets and rarities that printingDetails() reads, as the database joins them. */
    public function __construct(
        private readonly ?SetRepository $sets = null,
        private readonly ?RarityRepository $rarities = null,
    ) {
    }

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
    public function removeDuplicate(Card $duplicate, Card $kept): void
    {
        unset($this->cards[$duplicate->id()->toString()]);
    }

    #[\Override]
    public function find(CardId $id): ?Card
    {
        return $this->cards[$id->toString()] ?? null;
    }

    #[\Override]
    public function findFresh(CardId $id): ?Card
    {
        return $this->find($id);
    }

    #[\Override]
    public function ofSet(SetId $setId): array
    {
        $cards = array_values(array_filter($this->cards, static fn (Card $card): bool => $card->setId()->equals($setId)));
        usort($cards, static fn (Card $a, Card $b): int => $a->number() <=> $b->number());

        return $cards;
    }

    #[\Override]
    public function setIdsWithMissingImages(array $setIds, \DateTimeImmutable $attemptedBefore): array
    {
        $found = [];
        foreach ($setIds as $setId) {
            foreach ($this->cards as $card) {
                if ($card->setId()->equals($setId) && null === $card->imageKey() && (null === $card->imageAttemptedAt() || $card->imageAttemptedAt() < $attemptedBefore)) {
                    $found[$setId->toString()] = $setId;
                    break;
                }
            }
        }

        return array_values($found);
    }

    #[\Override]
    public function printingDetails(array $ids): array
    {
        if (null === $this->sets || null === $this->rarities) {
            throw new \LogicException('printingDetails() needs the set and rarity repositories.');
        }

        $found = [];
        foreach ($this->cards as $card) {
            foreach ($card->printings() as $printing) {
                $found[$printing->id()->toString()] = [$card, $printing];
            }
        }

        $details = [];
        foreach ($ids as $id) {
            if (!isset($found[$id->toString()]) || isset($details[$id->toString()])) {
                continue;
            }
            [$card, $printing] = $found[$id->toString()];
            try {
                $set = $this->sets->get($card->setId());
            } catch (SetNotFound) {
                continue;
            }
            $label = $printing->rarity()->toString();
            $short = $label;
            $order = Rarity::UNKNOWN_SORT_ORDER;
            foreach ($this->rarities->ofGame($set->game()) as $rarity) {
                if ($rarity->code->equals($printing->rarity())) {
                    [$label, $short, $order] = [$rarity->label, $rarity->shortLabel, $rarity->sortOrder];
                }
            }
            $details[$id->toString()] = new PrintingDetails(
                $printing->id(),
                $card->id(),
                $set->id(),
                $set->game(),
                $set->code(),
                $set->name(),
                $card->number(),
                $card->names(),
                $printing->rarity(),
                $label,
                $short,
                $printing->finish(),
                $order,
                $printing->cardmarketId() ?? $card->cardmarketId(),
            );
        }

        return array_values($details);
    }

    #[\Override]
    public function countBySets(array $setIds): array
    {
        $counts = [];
        foreach ($setIds as $setId) {
            $count = \count($this->ofSet($setId));
            if ($count > 0) {
                $counts[$setId->toString()] = $count;
            }
        }

        return $counts;
    }

    #[\Override]
    public function numbersBySets(array $setIds): array
    {
        $numbers = [];
        foreach ($setIds as $setId) {
            foreach ($this->ofSet($setId) as $card) {
                $numbers[$setId->toString()][$card->id()->toString()] = $card->number();
            }
        }

        return $numbers;
    }
}

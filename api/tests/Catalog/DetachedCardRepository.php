<?php

declare(strict_types=1);

namespace App\Tests\Catalog;

use App\Catalog\Domain\Card;
use App\Catalog\Domain\CardId;
use App\Catalog\Domain\Port\CardRepository;
use App\Catalog\Domain\SetId;
use App\Tests\Catalog\InMemory\InMemoryCardRepository;

/**
 * In-memory repository that hands out copies, like a database would: a change that is not saved is lost.
 */
final class DetachedCardRepository implements CardRepository
{
    private readonly InMemoryCardRepository $inner;

    public int $saves = 0;

    /** When set, thrown by every save(). */
    public ?\Throwable $failOnSave = null;

    public function __construct()
    {
        $this->inner = new InMemoryCardRepository();
    }

    public function seed(Card $card): void
    {
        $this->inner->save(clone $card);
    }

    #[\Override]
    public function save(Card $card): void
    {
        if (null !== $this->failOnSave) {
            throw $this->failOnSave;
        }
        ++$this->saves;
        $this->inner->save(clone $card);
    }

    #[\Override]
    public function find(CardId $id): ?Card
    {
        $card = $this->inner->find($id);

        return null === $card ? null : clone $card;
    }

    #[\Override]
    public function findFresh(CardId $id): ?Card
    {
        return $this->find($id);
    }

    #[\Override]
    public function ofSet(SetId $setId): array
    {
        return array_map(static fn (Card $card): Card => clone $card, $this->inner->ofSet($setId));
    }

    #[\Override]
    public function setIdsWithMissingImages(array $setIds, \DateTimeImmutable $attemptedBefore): array
    {
        return $this->inner->setIdsWithMissingImages($setIds, $attemptedBefore);
    }

    #[\Override]
    public function printingDetails(array $ids): array
    {
        return $this->inner->printingDetails($ids);
    }

    #[\Override]
    public function countBySets(array $setIds): array
    {
        return $this->inner->countBySets($setIds);
    }
}

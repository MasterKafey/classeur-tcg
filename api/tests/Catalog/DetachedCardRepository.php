<?php

declare(strict_types=1);

namespace App\Tests\Catalog;

use App\Catalog\Domain\Card;
use App\Catalog\Domain\CardId;
use App\Catalog\Domain\Port\CardRepository;
use App\Catalog\Domain\Port\RarityRepository;
use App\Catalog\Domain\Port\SetRepository;
use App\Catalog\Domain\Printing;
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

    /** The sets and rarities that printingDetails() reads, as InMemoryCardRepository takes them. */
    public function __construct(?SetRepository $sets = null, ?RarityRepository $rarities = null)
    {
        $this->inner = new InMemoryCardRepository($sets, $rarities);
    }

    public function seed(Card $card): void
    {
        $this->inner->save(self::copy($card));
    }

    #[\Override]
    public function save(Card $card): void
    {
        if (null !== $this->failOnSave) {
            throw $this->failOnSave;
        }
        ++$this->saves;
        $this->inner->save(self::copy($card));
    }

    #[\Override]
    public function removeDuplicate(Card $duplicate, Card $kept): void
    {
        $this->inner->removeDuplicate($duplicate, $kept);
    }

    #[\Override]
    public function find(CardId $id): ?Card
    {
        $card = $this->inner->find($id);

        return null === $card ? null : self::copy($card);
    }

    #[\Override]
    public function findFresh(CardId $id): ?Card
    {
        return $this->find($id);
    }

    #[\Override]
    public function ofSet(SetId $setId): array
    {
        return array_map(self::copy(...), $this->inner->ofSet($setId));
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

    #[\Override]
    public function numbersBySets(array $setIds): array
    {
        return $this->inner->numbersBySets($setIds);
    }

    /**
     * A copy that shares nothing mutable with the original: the card and each of its printings.
     */
    private static function copy(Card $card): Card
    {
        $copy = clone $card;
        $property = new \ReflectionProperty(Card::class, 'printings');
        /** @var list<Printing> $printings */
        $printings = $property->getValue($copy);
        $property->setValue($copy, array_map(static fn (Printing $printing): Printing => clone $printing, $printings));

        return $copy;
    }
}

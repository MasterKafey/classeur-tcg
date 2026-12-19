<?php

declare(strict_types=1);

namespace App\Tests\Catalog;

use App\Catalog\Domain\Card;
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

    public function __construct()
    {
        $this->inner = new InMemoryCardRepository();
    }

    public function seed(Card $card): void
    {
        $this->inner->save(clone $card);
    }

    public function save(Card $card): void
    {
        ++$this->saves;
        $this->inner->save(clone $card);
    }

    public function ofSet(SetId $setId): array
    {
        return array_map(static fn (Card $card): Card => clone $card, $this->inner->ofSet($setId));
    }
}

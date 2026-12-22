<?php

declare(strict_types=1);

namespace App\Catalog\Infrastructure\Persistence;

use App\Catalog\Application\Port\QuickEntryContents;
use App\Catalog\Application\Query\QuickEntryContent;
use App\Catalog\Domain\Port\CardRepository;
use App\Catalog\Domain\SetId;

/** Reads the content from the card repository, every time. */
final readonly class RepositoryQuickEntryContents implements QuickEntryContents
{
    public function __construct(private CardRepository $cards)
    {
    }

    #[\Override]
    public function of(SetId $set): QuickEntryContent
    {
        $cards = [];
        $printings = [];
        foreach ($this->cards->ofSet($set) as $card) {
            $cards[$card->number()] = ['cardId' => $card->id()->toString(), 'names' => $card->names()->toArray()];
            foreach ($card->printings() as $printing) {
                $printings[$card->number()][$printing->rarity()->toString()][$printing->finish()->value] = $printing->id()->toString();
            }
        }

        return new QuickEntryContent($cards, $printings);
    }

    #[\Override]
    public function forget(SetId $set): void
    {
    }
}

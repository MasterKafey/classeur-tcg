<?php

declare(strict_types=1);

namespace App\Catalog\Application\Query;

use App\Catalog\Domain\Port\CardRepository;
use App\Catalog\Domain\SetId;
use App\Shared\Application\QueryHandler;

/**
 * Every printing of a set, by card number then rarity order; empty for an unknown or malformed set.
 */
final readonly class GetSetPrintingsHandler implements QueryHandler
{
    public function __construct(private CardRepository $cards)
    {
    }

    /**
     * @return list<PrintingView>
     */
    public function __invoke(GetSetPrintings $query): array
    {
        try {
            $setId = SetId::fromString($query->setId);
        } catch (\InvalidArgumentException) {
            return [];
        }

        $ids = [];
        foreach ($this->cards->ofSet($setId) as $card) {
            foreach ($card->printings() as $printing) {
                $ids[] = $printing->id();
            }
        }

        $views = array_map(PrintingView::fromDetails(...), $this->cards->printingDetails($ids));
        usort($views, static fn (PrintingView $a, PrintingView $b): int => [$a->number, $a->raritySortOrder, $a->finish] <=> [$b->number, $b->raritySortOrder, $b->finish]);

        return $views;
    }
}

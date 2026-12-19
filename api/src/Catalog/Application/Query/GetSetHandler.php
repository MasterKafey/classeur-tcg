<?php

declare(strict_types=1);

namespace App\Catalog\Application\Query;

use App\Catalog\Application\Command\SyncSetContentHandler;
use App\Catalog\Application\Identifiers;
use App\Catalog\Domain\Card;
use App\Catalog\Domain\Port\CardRepository;
use App\Catalog\Domain\Port\RarityRepository;
use App\Catalog\Domain\Port\SetRepository;
use App\Catalog\Domain\Printing;
use App\Catalog\Domain\Rarity;
use App\Shared\Application\QueryHandler;

/**
 * @phpstan-import-type CardView from SetDetail
 * @phpstan-import-type PrintingView from SetDetail
 */
final readonly class GetSetHandler implements QueryHandler
{
    public function __construct(
        private SetRepository $sets,
        private CardRepository $cards,
        private RarityRepository $rarities,
    ) {
    }

    public function __invoke(GetSet $query): SetDetail
    {
        $set = $this->sets->get(Identifiers::setId($query->setId));

        $rarities = [];
        foreach ($this->rarities->ofGame($set->game()) as $rarity) {
            $rarities[$rarity->code->toString()] = $rarity;
        }

        $cards = $this->cards->ofSet($set->id());
        usort($cards, static fn (Card $a, Card $b): int => strnatcmp($a->number(), $b->number()));

        return new SetDetail(
            SetSummary::fromSet($set),
            array_map(fn (Card $card): array => $this->cardView($card, $rarities), $cards),
        );
    }

    /**
     * @param array<string, Rarity> $rarities
     *
     * @return CardView
     */
    private function cardView(Card $card, array $rarities): array
    {
        $printings = $card->printings();
        $order = static fn (Printing $printing): array => [
            $rarities[$printing->rarity()->toString()]->sortOrder ?? SyncSetContentHandler::UNKNOWN_RARITY_ORDER,
            $printing->rarity()->toString(),
            $printing->finish()->value,
        ];
        usort($printings, static fn (Printing $a, Printing $b): int => $order($a) <=> $order($b));

        return [
            'id' => $card->id()->toString(),
            'number' => $card->number(),
            'names' => $card->names()->toArray(),
            'attributes' => $card->attributes(),
            'imageKey' => $card->imageKey(),
            'printings' => array_map(static fn (Printing $printing): array => self::printingView($printing, $rarities), $printings),
        ];
    }

    /**
     * @param array<string, Rarity> $rarities
     *
     * @return PrintingView
     */
    private static function printingView(Printing $printing, array $rarities): array
    {
        $code = $printing->rarity()->toString();
        $rarity = $rarities[$code] ?? null;

        return [
            'id' => $printing->id()->toString(),
            'rarity' => [
                'code' => $code,
                'label' => $rarity->label ?? $code,
                'shortLabel' => $rarity->shortLabel ?? $code,
                'prestige' => $rarity->prestige ?? false,
            ],
            'finish' => $printing->finish()->value,
        ];
    }
}

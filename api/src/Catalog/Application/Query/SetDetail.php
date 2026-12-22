<?php

declare(strict_types=1);

namespace App\Catalog\Application\Query;

/**
 * A set with its cards, sorted by number (natural order), each card's printings sorted by rarity order.
 * The image key is turned into a URL by the Presentation layer.
 *
 * @phpstan-type RarityView array{code: string, label: string, shortLabel: string, prestige: bool, quickHint: string|null}
 * @phpstan-type SetPrintingView array{id: string, rarity: RarityView, finish: string, imageKey: string|null}
 * @phpstan-type CardView array{id: string, number: string, names: array<string, string>, attributes: array<string, mixed>, imageKey: string|null, printings: list<SetPrintingView>}
 */
final readonly class SetDetail
{
    /**
     * @param list<CardView> $cards
     */
    public function __construct(
        public SetSummary $summary,
        public array $cards,
    ) {
    }
}

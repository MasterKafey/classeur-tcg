<?php

declare(strict_types=1);

namespace App\Catalog\Application\Query;

/**
 * A set with its cards, sorted by number (natural order), each card's printings sorted by rarity order, and its French
 * edition when it has its own card list (each card in it gets its French number; the order stays the set's).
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
        public ?FrenchEditionView $frenchEdition = null,
    ) {
    }

    /**
     * The set as the API shows it: each image key becomes a URL under the given prefix (null without an image).
     *
     * @return array{id: string, game: string, code: string, name: string, releaseDate: string|null, declaredCardCount: int, status: string, regionalCodes: array<string, string>, region: string|null, frenchEdition: array{code: string, cardCount: int}|null, cards: list<array<string, mixed>>}
     */
    public function toPayload(string $imageUrlPrefix): array
    {
        $imageUrl = static fn (?string $imageKey): ?string => null === $imageKey ? null : $imageUrlPrefix.$imageKey;
        $french = $this->frenchEdition;

        return [
            'id' => $this->summary->id,
            'game' => $this->summary->game,
            'code' => $this->summary->code,
            'name' => $this->summary->name,
            'releaseDate' => $this->summary->releaseDate,
            'declaredCardCount' => $this->summary->declaredCardCount,
            'status' => $this->summary->status,
            'regionalCodes' => $this->summary->regionalCodes,
            'region' => $this->summary->region,
            'frenchEdition' => null === $french ? null : ['code' => $french->code, 'cardCount' => $french->cardCount],
            'cards' => array_map(static function (array $card) use ($imageUrl, $french): array {
                $imageKey = $card['imageKey'];
                unset($card['imageKey']);
                $card['imageUrl'] = $imageUrl($imageKey);
                $card['printings'] = array_map(static function (array $printing) use ($imageUrl): array {
                    $printingKey = $printing['imageKey'];
                    unset($printing['imageKey']);
                    $printing['imageUrl'] = $imageUrl($printingKey);

                    return $printing;
                }, $card['printings']);
                $card['frenchNumber'] = $french?->numbers[$card['id']] ?? null;

                return $card;
            }, $this->cards),
        ];
    }
}

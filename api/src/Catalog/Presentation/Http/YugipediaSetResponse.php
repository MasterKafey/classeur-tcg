<?php

declare(strict_types=1);

namespace App\Catalog\Presentation\Http;

use App\Catalog\Application\Query\OnDemandSetView;
use OpenApi\Attributes as OA;

#[OA\Schema(schema: 'YugipediaSetResponse', required: ['reference', 'page', 'name', 'code', 'region', 'cardCount', 'releaseDate', 'addable', 'refusal', 'existingSetId', 'existingSetCode'])]
final readonly class YugipediaSetResponse
{
    public function __construct(
        #[OA\Property(description: 'The card list the set is added from: send it back to add the set.', example: 'Set Card Lists:Structure Deck: Kaiba Volume 2 (OCG-JP)')]
        public string $reference,
        #[OA\Property(description: 'The Yugipedia page of the set.', example: 'Structure Deck: Kaiba Volume 2')]
        public string $page,
        #[OA\Property(example: 'Structure Deck: Kaiba Volume 2')]
        public string $name,
        #[OA\Property(description: 'The code printed on the cards.', example: 'SK2')]
        public string $code,
        #[OA\Property(description: 'Region of the card list (JP, EN...).', nullable: true, example: 'JP')]
        public ?string $region,
        #[OA\Property(description: 'Numbers the card list holds.', example: 57)]
        public int $cardCount,
        #[OA\Property(format: 'date', nullable: true, example: '2003-12-11')]
        public ?string $releaseDate,
        #[OA\Property(description: 'Whether the set can be added.')]
        public bool $addable,
        #[OA\Property(description: 'Why it cannot: already in the catalogue, more than 1000 cards, no numbered card, code unfit for the catalogue.', enum: ['exists', 'too_many_cards', 'no_cards', 'unfit_code'], nullable: true)]
        public ?string $refusal,
        #[OA\Property(description: 'The set of the catalogue it already is.', format: 'uuid', nullable: true)]
        public ?string $existingSetId,
        #[OA\Property(description: 'The code of that set.', nullable: true, example: 'SK2')]
        public ?string $existingSetCode,
    ) {
    }

    public static function fromView(OnDemandSetView $view): self
    {
        return new self($view->reference, $view->page, $view->name, $view->code, $view->region, $view->cardCount, $view->releaseDate, $view->addable, $view->refusal, $view->existingSetId, $view->existingSetCode);
    }
}

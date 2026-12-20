<?php

declare(strict_types=1);

namespace App\Collection\Presentation\Http;

use App\Collection\Application\Query\SetProgressView;
use OpenApi\Attributes as OA;

#[OA\Schema(schema: 'SetProgressView', required: ['setId', 'cardCount', 'ownedCards', 'copies', 'duplicates'])]
final readonly class SetProgressResponse
{
    private function __construct(
        #[OA\Property(format: 'uuid')]
        public string $setId,
        #[OA\Property(description: 'Cards synchronised in the set (0 while it is not synchronised).', example: 101)]
        public int $cardCount,
        #[OA\Property(description: 'Distinct cards held in at least one copy, all printings and languages together.', example: 42)]
        public int $ownedCards,
        #[OA\Property(description: 'Sum of the quantities.', example: 57)]
        public int $copies,
        #[OA\Property(description: 'Sum, card by card, of max(copies of the card - 1, 0).', example: 15)]
        public int $duplicates,
    ) {
    }

    public static function fromView(SetProgressView $view): self
    {
        return new self($view->setId, $view->cardCount, $view->ownedCards, $view->copies, $view->duplicates);
    }
}

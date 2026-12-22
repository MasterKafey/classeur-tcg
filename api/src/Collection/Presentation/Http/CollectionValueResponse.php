<?php

declare(strict_types=1);

namespace App\Collection\Presentation\Http;

use App\Collection\Application\Query\CollectionValueView;
use OpenApi\Attributes as OA;

#[OA\Schema(schema: 'CollectionValueView', required: ['currency', 'priceDate', 'totalCents', 'pricedCopies', 'unpricedCopies', 'sets'])]
final readonly class CollectionValueResponse
{
    /**
     * @param list<SetValueResponse> $sets
     */
    private function __construct(
        #[OA\Property(enum: ['EUR'], example: 'EUR')]
        public string $currency,
        #[OA\Property(format: 'date', example: '2026-12-20', nullable: true, description: 'The most recent date among the prices used; null without any price.')]
        public ?string $priceDate,
        #[OA\Property(description: 'Sum of quantity x reference price, in euro cents.', example: 125000)]
        public int $totalCents,
        #[OA\Property(description: 'Copies of printings that have a price.', example: 400)]
        public int $pricedCopies,
        #[OA\Property(description: 'Copies of printings without price: they are worth 0.', example: 3)]
        public int $unpricedCopies,
        #[OA\Property(description: 'One entry per set with copies held, by set id.', type: 'array', items: new OA\Items(
            required: ['setId', 'valueCents', 'pricedCopies', 'unpricedCopies'],
            properties: [
                new OA\Property(property: 'setId', type: 'string', format: 'uuid'),
                new OA\Property(property: 'valueCents', type: 'integer', description: 'Worth of the copies held in the set, in euro cents.', example: 12500),
                new OA\Property(property: 'pricedCopies', type: 'integer', description: 'Copies of printings that have a price.', example: 40),
                new OA\Property(property: 'unpricedCopies', type: 'integer', description: 'Copies of printings without price: they are worth 0.', example: 3),
            ],
            type: 'object',
        ))]
        public array $sets,
    ) {
    }

    public static function fromView(CollectionValueView $view): self
    {
        return new self(
            'EUR',
            $view->priceDate,
            $view->totalCents,
            $view->pricedCopies,
            $view->unpricedCopies,
            array_map(SetValueResponse::fromView(...), $view->sets),
        );
    }
}

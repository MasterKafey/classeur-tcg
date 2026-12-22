<?php

declare(strict_types=1);

namespace App\Collection\Presentation\Http;

use App\Collection\Application\Query\ShowcaseCardView;
use OpenApi\Attributes as OA;

/**
 * The best cards of the user. The image key becomes an API URL here, in the form the set detail uses.
 */
#[OA\Schema(schema: 'ShowcaseResponse', required: ['cards'])]
final readonly class ShowcaseResponse
{
    private const IMAGE_URL_PREFIX = '/api/catalog/images/';

    /**
     * @param list<array<string, mixed>> $cards
     */
    private function __construct(
        #[OA\Property(type: 'array', description: 'Zero to three cards, the best first.', items: new OA\Items(
            required: ['printingId', 'setId', 'setCode', 'setName', 'number', 'names', 'rarity', 'imageUrl', 'priceCents'],
            properties: [
                new OA\Property(property: 'printingId', type: 'string', format: 'uuid'),
                new OA\Property(property: 'setId', type: 'string', format: 'uuid'),
                new OA\Property(property: 'setCode', type: 'string', example: 'MAMO'),
                new OA\Property(property: 'setName', type: 'string'),
                new OA\Property(property: 'number', type: 'string', example: '001'),
                new OA\Property(property: 'names', type: 'object', additionalProperties: new OA\AdditionalProperties(type: 'string'), description: 'Name of the card by language.'),
                new OA\Property(property: 'rarity', type: 'string', example: 'SR', description: 'Code of the rarity.'),
                new OA\Property(property: 'imageUrl', type: 'string', example: '/api/catalog/images/yugioh/MAMO/001.jpg'),
                new OA\Property(property: 'priceCents', type: 'integer', nullable: true, example: 150, description: 'Reference price in euro cents; null when the printing has no price.'),
            ],
            type: 'object',
        ))]
        public array $cards,
    ) {
    }

    /**
     * @param list<ShowcaseCardView> $views
     */
    public static function fromViews(array $views): self
    {
        return new self(array_map(static fn (ShowcaseCardView $view): array => [
            'printingId' => $view->printingId,
            'setId' => $view->setId,
            'setCode' => $view->setCode,
            'setName' => $view->setName,
            'number' => $view->number,
            'names' => $view->names,
            'rarity' => $view->rarity,
            'imageUrl' => self::IMAGE_URL_PREFIX.$view->imageKey,
            'priceCents' => $view->priceCents,
        ], $views));
    }
}

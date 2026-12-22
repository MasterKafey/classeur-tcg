<?php

declare(strict_types=1);

namespace App\Catalog\Presentation\Http;

use App\Catalog\Application\Query\SetDetail;
use OpenApi\Attributes as OA;

/**
 * A set with its cards. The image key becomes an API URL here (the image is served by the API, never by the source).
 */
#[OA\Schema(schema: 'SetDetailResponse', required: ['id', 'game', 'code', 'name', 'releaseDate', 'declaredCardCount', 'status', 'cards'])]
final readonly class SetDetailResponse
{
    private const IMAGE_URL_PREFIX = '/api/catalog/images/';

    /**
     * @param list<array<string, mixed>> $cards
     */
    private function __construct(
        #[OA\Property(format: 'uuid', example: '0197c4e0-5f3a-7b2c-9d1e-8a4b6c2d1e0f')]
        public string $id,
        #[OA\Property(example: 'yugioh')]
        public string $game,
        #[OA\Property(example: 'MAMO')]
        public string $code,
        public string $name,
        #[OA\Property(format: 'date', nullable: true)]
        public ?string $releaseDate,
        public int $declaredCardCount,
        #[OA\Property(enum: ['listed', 'queued', 'syncing', 'ready', 'failed'])]
        public string $status,
        #[OA\Property(type: 'array', items: new OA\Items(
            required: ['id', 'number', 'names', 'attributes', 'imageUrl', 'printings'],
            properties: [
                new OA\Property(property: 'id', type: 'string', format: 'uuid'),
                new OA\Property(property: 'number', type: 'string', example: '001'),
                new OA\Property(property: 'names', type: 'object', additionalProperties: new OA\AdditionalProperties(type: 'string')),
                new OA\Property(property: 'attributes', type: 'object', additionalProperties: true),
                new OA\Property(property: 'imageUrl', type: 'string', nullable: true, example: '/api/catalog/images/yugioh/MAMO/001.jpg'),
                new OA\Property(property: 'printings', type: 'array', items: new OA\Items(
                    required: ['id', 'rarity', 'finish', 'imageUrl'],
                    properties: [
                        new OA\Property(property: 'id', type: 'string', format: 'uuid'),
                        new OA\Property(property: 'rarity', required: ['code', 'label', 'shortLabel', 'prestige', 'quickHint'], properties: [
                            new OA\Property(property: 'code', type: 'string', example: 'SR'),
                            new OA\Property(property: 'label', type: 'string', example: 'Super Rare'),
                            new OA\Property(property: 'shortLabel', type: 'string', example: 'Super'),
                            new OA\Property(property: 'prestige', type: 'boolean'),
                            new OA\Property(property: 'quickHint', type: 'string', nullable: true, example: 'super', description: 'What to type in quick entry to get this rarity; null when the rarity has no example.'),
                        ], type: 'object'),
                        new OA\Property(property: 'finish', type: 'string', example: 'normal'),
                        new OA\Property(property: 'imageUrl', type: 'string', nullable: true, example: '/api/catalog/images/yugioh/MAMO/001-EA.jpg', description: 'The image of this printing; null until it is downloaded.'),
                    ],
                    type: 'object',
                )),
            ],
            type: 'object',
        ))]
        public array $cards,
    ) {
    }

    public static function fromDetail(SetDetail $detail): self
    {
        $summary = $detail->summary;

        return new self(
            $summary->id,
            $summary->game,
            $summary->code,
            $summary->name,
            $summary->releaseDate,
            $summary->declaredCardCount,
            $summary->status,
            array_map(static function (array $card): array {
                $imageKey = $card['imageKey'];
                unset($card['imageKey']);
                $card['imageUrl'] = self::imageUrl($imageKey);
                $card['printings'] = array_map(static function (array $printing): array {
                    $printingKey = $printing['imageKey'];
                    unset($printing['imageKey']);
                    $printing['imageUrl'] = self::imageUrl($printingKey);

                    return $printing;
                }, $card['printings']);

                return $card;
            }, $detail->cards),
        );
    }

    private static function imageUrl(?string $imageKey): ?string
    {
        return null === $imageKey ? null : self::IMAGE_URL_PREFIX.$imageKey;
    }
}

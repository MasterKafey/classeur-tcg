<?php

declare(strict_types=1);

namespace App\Catalog\Presentation\Http;

use App\Catalog\Application\Query\SetDetail;
use OpenApi\Attributes as OA;

/**
 * A set with its cards. Image keys become API URLs under the images prefix (the image is served by the API, never by
 * the source).
 */
#[OA\Schema(schema: 'SetDetailResponse', required: ['id', 'game', 'code', 'name', 'releaseDate', 'declaredCardCount', 'status', 'regionalCodes', 'region', 'frenchEdition', 'cards'])]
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
        #[OA\Property(type: 'object', description: 'Codes of the set in other regions when they differ from its own (Yu-Gi-Oh!: LOB is LDD in French), by region (fr, de, it, es, pt, eu); empty object when none.', additionalProperties: new OA\AdditionalProperties(type: 'string'), example: ['fr' => 'LDD'])]
        public object $regionalCodes,
        #[OA\Property(description: 'Region of the cards of a set added on demand from Yugipedia (JP for a Japanese set); null for the sets of the game source.', nullable: true, example: 'JP')]
        public ?string $region,
        /** @var array{code: string, cardCount: int}|null */
        #[OA\Property(
            description: 'The French edition of the set when it was printed with its own card list (Yu-Gi-Oh!: SDK is DDK in French, 46 of its 50 cards): its code without the language letter and its number of cards. Null when the set has none (the French cards share the English numbering). Display data: a card keeps its number.',
            required: ['code', 'cardCount'],
            properties: [
                new OA\Property(property: 'code', type: 'string', example: 'DDK'),
                new OA\Property(property: 'cardCount', type: 'integer', example: 46),
            ],
            type: 'object',
            nullable: true,
        )]
        public ?array $frenchEdition,
        #[OA\Property(type: 'array', items: new OA\Items(
            required: ['id', 'number', 'names', 'attributes', 'imageUrl', 'printings', 'frenchNumber'],
            properties: [
                new OA\Property(property: 'id', type: 'string', format: 'uuid'),
                new OA\Property(property: 'number', type: 'string', example: '001'),
                new OA\Property(property: 'names', type: 'object', additionalProperties: new OA\AdditionalProperties(type: 'string')),
                new OA\Property(property: 'attributes', type: 'object', additionalProperties: true),
                new OA\Property(property: 'imageUrl', type: 'string', nullable: true, example: '/api/catalog/images/yugioh/MAMO/001.jpg'),
                new OA\Property(property: 'frenchNumber', type: 'string', nullable: true, example: 'F012', description: 'The number of the card in the French edition, as printed after its code (DDK-F012); null without a French edition or for a card absent from it.'),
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
        $payload = $detail->toPayload(self::IMAGE_URL_PREFIX);

        return new self(
            $payload['id'],
            $payload['game'],
            $payload['code'],
            $payload['name'],
            $payload['releaseDate'],
            $payload['declaredCardCount'],
            $payload['status'],
            (object) $payload['regionalCodes'],
            $payload['region'],
            $payload['frenchEdition'],
            $payload['cards'],
        );
    }
}

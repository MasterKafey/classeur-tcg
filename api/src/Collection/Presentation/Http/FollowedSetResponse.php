<?php

declare(strict_types=1);

namespace App\Collection\Presentation\Http;

use App\Catalog\Application\Query\SetCoverView;
use App\Collection\Application\Query\FollowedSetView;
use OpenApi\Attributes as OA;

#[OA\Schema(schema: 'FollowedSetResponse', required: ['id', 'game', 'code', 'name', 'releaseDate', 'declaredCardCount', 'status', 'regionalCodes', 'region', 'followedAt', 'cover'])]
final readonly class FollowedSetResponse
{
    private const IMAGE_URL_PREFIX = '/api/catalog/images/';

    public function __construct(
        #[OA\Property(format: 'uuid', example: '0197c4e0-5f3a-7b2c-9d1e-8a4b6c2d1e0f')]
        public string $id,
        #[OA\Property(example: 'yugioh')]
        public string $game,
        #[OA\Property(example: 'MAMO')]
        public string $code,
        #[OA\Property(example: 'Mystic Armory')]
        public string $name,
        #[OA\Property(format: 'date', example: '2026-01-16', nullable: true)]
        public ?string $releaseDate,
        public int $declaredCardCount,
        #[OA\Property(enum: ['listed', 'queued', 'syncing', 'ready', 'failed'])]
        public string $status,
        #[OA\Property(type: 'object', description: 'Codes of the set in other regions when they differ from its own (Yu-Gi-Oh!: LOB is LDD in French), by region (fr, de, it, es, pt, eu); empty object when none.', additionalProperties: new OA\AdditionalProperties(type: 'string'), example: ['fr' => 'LDD'])]
        public object $regionalCodes,
        #[OA\Property(description: 'Region of the cards of a set added on demand from Yugipedia (JP for a Japanese set); null for the sets of the game source.', nullable: true, example: 'JP')]
        public ?string $region,
        #[OA\Property(format: 'date-time', example: '2026-02-03T10:00:00+00:00')]
        public string $followedAt,
        /**
         * @var list<array{imageUrl: string, rarity: string, number: string}>
         */
        #[OA\Property(type: 'array', maxItems: 3, description: 'Up to three printings that stand for the set, the owned and the rarer first; empty when the set is not ready or has no image.', items: new OA\Items(
            required: ['imageUrl', 'rarity', 'number'],
            properties: [
                new OA\Property(property: 'imageUrl', type: 'string', example: '/api/catalog/images/yugioh/MAMO/001.jpg'),
                new OA\Property(property: 'rarity', type: 'string', example: 'SR', description: 'Code of the rarity.'),
                new OA\Property(property: 'number', type: 'string', example: '001'),
            ],
            type: 'object',
        ))]
        public array $cover,
    ) {
    }

    public static function fromView(FollowedSetView $view): self
    {
        return new self(
            $view->set->id,
            $view->set->game,
            $view->set->code,
            $view->set->name,
            $view->set->releaseDate,
            $view->set->declaredCardCount,
            $view->set->status,
            (object) $view->set->regionalCodes,
            $view->set->region,
            $view->followedAt,
            self::coverPayload($view->cover),
        );
    }

    /**
     * The cover as the API shows it (also on public profiles).
     *
     * @param list<SetCoverView> $cover
     *
     * @return list<array{imageUrl: string, rarity: string, number: string}>
     */
    public static function coverPayload(array $cover): array
    {
        return array_map(static fn (SetCoverView $printing): array => [
            'imageUrl' => self::IMAGE_URL_PREFIX.$printing->imageKey,
            'rarity' => $printing->rarity,
            'number' => $printing->number,
        ], $cover);
    }
}

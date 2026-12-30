<?php

declare(strict_types=1);

namespace App\Collection\Presentation\Http;

use App\Collection\Application\Query\FollowedSetView;
use App\Collection\Application\Query\SetProgressView;
use OpenApi\Attributes as OA;

/**
 * A set followed by the owner of a public profile: no follow date, the completion the owner sees on their tile.
 */
#[OA\Schema(schema: 'PublicProfileSetResponse', required: ['id', 'game', 'code', 'name', 'releaseDate', 'declaredCardCount', 'status', 'regionalCodes', 'region', 'cardCount', 'ownedCardCount', 'cover'])]
final readonly class PublicProfileSetResponse
{
    /**
     * @param list<array{imageUrl: string, rarity: string, number: string}> $cover
     */
    private function __construct(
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
        #[OA\Property(description: 'Cards of the set in the catalogue (0 while it is not synchronised).', minimum: 0, example: 12)]
        public int $cardCount,
        #[OA\Property(description: 'Distinct cards of the set the owner holds.', minimum: 0, example: 2)]
        public int $ownedCardCount,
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

    public static function fromView(FollowedSetView $view, ?SetProgressView $progress): self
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
            $progress->cardCount ?? 0,
            $progress->ownedCards ?? 0,
            FollowedSetResponse::coverPayload($view->cover),
        );
    }
}

<?php

declare(strict_types=1);

namespace App\Collection\Presentation\Http;

use App\Collection\Application\Query\FollowedSetView;
use OpenApi\Attributes as OA;

#[OA\Schema(schema: 'FollowedSetResponse', required: ['id', 'game', 'code', 'name', 'releaseDate', 'declaredCardCount', 'status', 'followedAt'])]
final readonly class FollowedSetResponse
{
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
        #[OA\Property(format: 'date-time', example: '2026-02-03T10:00:00+00:00')]
        public string $followedAt,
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
            $view->followedAt,
        );
    }
}

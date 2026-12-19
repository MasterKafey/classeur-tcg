<?php

declare(strict_types=1);

namespace App\Catalog\Presentation\Http;

use App\Catalog\Application\Query\SetSummary;
use OpenApi\Attributes as OA;

#[OA\Schema(schema: 'SetSummaryResponse', required: ['id', 'game', 'code', 'name', 'releaseDate', 'declaredCardCount', 'status'])]
final readonly class SetSummaryResponse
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
    ) {
    }

    public static function fromSummary(SetSummary $summary): self
    {
        return new self(
            $summary->id,
            $summary->game,
            $summary->code,
            $summary->name,
            $summary->releaseDate,
            $summary->declaredCardCount,
            $summary->status,
        );
    }
}

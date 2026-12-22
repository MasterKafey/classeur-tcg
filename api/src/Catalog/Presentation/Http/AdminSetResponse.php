<?php

declare(strict_types=1);

namespace App\Catalog\Presentation\Http;

use App\Catalog\Application\Query\AdminSetView;
use OpenApi\Attributes as OA;

#[OA\Schema(schema: 'AdminSetResponse', required: ['id', 'code', 'name', 'releaseDate', 'status', 'enabledByAdmin', 'followers', 'contentSyncedAt', 'syncError'])]
final readonly class AdminSetResponse
{
    public function __construct(
        #[OA\Property(format: 'uuid', example: '0197c4e0-5f3a-7b2c-9d1e-8a4b6c2d1e0f')]
        public string $id,
        #[OA\Property(example: 'MAMO')]
        public string $code,
        #[OA\Property(example: 'Mystic Armory')]
        public string $name,
        #[OA\Property(format: 'date', example: '2026-01-16', nullable: true)]
        public ?string $releaseDate,
        #[OA\Property(enum: ['listed', 'queued', 'syncing', 'ready', 'failed'])]
        public string $status,
        public bool $enabledByAdmin,
        #[OA\Property(description: 'People following the set.')]
        public int $followers,
        #[OA\Property(format: 'date-time', nullable: true)]
        public ?string $contentSyncedAt,
        #[OA\Property(enum: ['source_unavailable', 'source_empty', 'invalid_source_data'], nullable: true)]
        public ?string $syncError,
    ) {
    }

    public static function fromView(AdminSetView $view): self
    {
        return new self(
            $view->id,
            $view->code,
            $view->name,
            $view->releaseDate,
            $view->status,
            $view->enabledByAdmin,
            $view->followers,
            $view->contentSyncedAt,
            $view->syncError,
        );
    }
}

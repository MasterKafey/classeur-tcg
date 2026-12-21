<?php

declare(strict_types=1);

namespace App\Catalog\Presentation\Http;

use App\Catalog\Application\Query\NameCorrectionView;
use OpenApi\Attributes as OA;

#[OA\Schema(schema: 'NameCorrectionResponse', required: ['id', 'cardId', 'setId', 'setCode', 'cardNumber', 'language', 'currentName', 'englishName', 'proposedName', 'status', 'proposedBy', 'proposedByName', 'proposedAt', 'decidedAt', 'acceptedName'])]
final readonly class NameCorrectionResponse
{
    public function __construct(
        #[OA\Property(format: 'uuid', example: '0197c4e0-5f3a-7b2c-9d1e-8a4b6c2d1e0f')]
        public string $id,
        #[OA\Property(format: 'uuid', example: '0197c4e0-5f3a-7b2c-9d1e-8a4b6c2d1e0f')]
        public string $cardId,
        #[OA\Property(format: 'uuid', example: '0197c4e0-5f3a-7b2c-9d1e-8a4b6c2d1e0f')]
        public string $setId,
        #[OA\Property(example: 'MAMO')]
        public string $setCode,
        #[OA\Property(example: '001')]
        public string $cardNumber,
        #[OA\Property(enum: ['fr', 'en', 'de', 'it', 'es', 'pt'])]
        public string $language,
        #[OA\Property(description: 'The name now shown in this language.', nullable: true)]
        public ?string $currentName,
        #[OA\Property(nullable: true)]
        public ?string $englishName,
        public string $proposedName,
        #[OA\Property(enum: ['pending', 'accepted', 'rejected'])]
        public string $status,
        #[OA\Property(format: 'uuid', nullable: true, description: 'The author. Deleting an account deletes its proposals, so it is filled in practice; nullable only because the column is.')]
        public ?string $proposedBy,
        #[OA\Property(nullable: true, description: 'Only filled for administrators.')]
        public ?string $proposedByName,
        #[OA\Property(format: 'date-time', example: '2026-02-03T10:00:00+00:00')]
        public string $proposedAt,
        #[OA\Property(format: 'date-time', nullable: true)]
        public ?string $decidedAt,
        #[OA\Property(nullable: true, description: 'The name the card received, when accepted (the administrator may have adjusted it).')]
        public ?string $acceptedName,
    ) {
    }

    public static function fromView(NameCorrectionView $view): self
    {
        return new self(
            $view->id,
            $view->cardId,
            $view->setId,
            $view->setCode,
            $view->cardNumber,
            $view->language,
            $view->currentName,
            $view->englishName,
            $view->proposedName,
            $view->status,
            $view->proposedBy,
            $view->proposedByName,
            $view->proposedAt,
            $view->decidedAt,
            $view->acceptedName,
        );
    }
}

<?php

declare(strict_types=1);

namespace App\Collection\Presentation\Http;

use App\Collection\Application\Query\BatchView;
use OpenApi\Attributes as OA;

#[OA\Schema(schema: 'BatchView', required: ['id', 'kind', 'createdAt', 'undoneAt', 'set', 'totalApplied', 'movements'])]
final readonly class BatchResponse
{
    /**
     * @param array{id: string, code: string, name: string}|null                                                                                                                      $set
     * @param list<array{printingId: string, number: string, rarityShortLabel: string, rarityCode: string, finish: string, language: string, requestedDelta: int, appliedDelta: int}> $movements
     */
    private function __construct(
        #[OA\Property(format: 'uuid')]
        public string $id,
        #[OA\Property(enum: ['quick_entry', 'adjustment', 'undo', 'import'])]
        public string $kind,
        #[OA\Property(format: 'date-time', example: '2026-12-20T10:00:00+00:00')]
        public string $createdAt,
        #[OA\Property(format: 'date-time', nullable: true)]
        public ?string $undoneAt,
        #[OA\Property(
            required: ['id', 'code', 'name'],
            properties: [
                new OA\Property(property: 'id', type: 'string', format: 'uuid'),
                new OA\Property(property: 'code', type: 'string', example: 'MAMO'),
                new OA\Property(property: 'name', type: 'string', example: 'Mystic Armory'),
            ],
            type: 'object',
            nullable: true,
        )]
        public ?array $set,
        #[OA\Property(description: 'Sum of the deltas actually applied.', example: 3)]
        public int $totalApplied,
        #[OA\Property(type: 'array', items: new OA\Items(
            required: ['printingId', 'number', 'rarityShortLabel', 'rarityCode', 'finish', 'language', 'requestedDelta', 'appliedDelta'],
            properties: [
                new OA\Property(property: 'printingId', type: 'string', format: 'uuid'),
                new OA\Property(property: 'number', type: 'string', example: '034'),
                new OA\Property(property: 'rarityShortLabel', type: 'string', example: 'Secrète'),
                new OA\Property(property: 'rarityCode', type: 'string', example: 'SCR'),
                new OA\Property(property: 'finish', type: 'string', enum: ['normal', 'foil', 'etched', 'holo', 'reverse', 'pokeball', 'masterball', 'cosmos', 'beta']),
                new OA\Property(property: 'language', type: 'string', enum: ['fr', 'en', 'de', 'it', 'es', 'pt']),
                new OA\Property(property: 'requestedDelta', type: 'integer', example: -2),
                new OA\Property(property: 'appliedDelta', type: 'integer', example: -1, description: 'The delta once the quantity stopped at 0.'),
            ],
            type: 'object',
        ))]
        public array $movements,
    ) {
    }

    public static function fromView(BatchView $view): self
    {
        return new self($view->id, $view->kind, $view->createdAt, $view->undoneAt, $view->set, $view->totalApplied, $view->movements);
    }
}

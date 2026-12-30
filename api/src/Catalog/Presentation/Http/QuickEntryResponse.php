<?php

declare(strict_types=1);

namespace App\Catalog\Presentation\Http;

use App\Catalog\Application\Query\QuickEntryResult;
use OpenApi\Attributes as OA;

/**
 * The reading of a quick-entry text.
 */
#[OA\Schema(schema: 'QuickEntryResult', required: ['lines', 'rejected'])]
final readonly class QuickEntryResponse
{
    /**
     * @param list<array<string, mixed>> $lines
     * @param list<array<string, mixed>> $rejected
     */
    private function __construct(
        #[OA\Property(type: 'array', items: new OA\Items(
            required: ['printingId', 'cardId', 'number', 'rarityCode', 'rarityShortLabel', 'quantity', 'finish', 'cardNames'],
            properties: [
                new OA\Property(property: 'printingId', type: 'string', format: 'uuid'),
                new OA\Property(property: 'cardId', type: 'string', format: 'uuid'),
                new OA\Property(property: 'number', type: 'string', example: '034'),
                new OA\Property(property: 'rarityCode', type: 'string', example: 'SCR'),
                new OA\Property(property: 'rarityShortLabel', type: 'string', example: 'Secrète'),
                new OA\Property(property: 'quantity', type: 'integer', example: 1),
                new OA\Property(property: 'finish', type: 'string', enum: ['normal', 'foil', 'etched', 'holo', 'reverse', 'pokeball', 'masterball', 'cosmos', 'beta']),
                new OA\Property(property: 'cardNames', type: 'object', additionalProperties: new OA\AdditionalProperties(type: 'string')),
            ],
            type: 'object',
        ))]
        public array $lines,
        #[OA\Property(type: 'array', items: new OA\Items(
            required: ['token', 'reason'],
            properties: [
                new OA\Property(property: 'token', type: 'string', example: '999 c'),
                new OA\Property(property: 'reason', type: 'string', enum: ['unknown_number', 'unknown_rarity', 'rarity_not_in_card', 'unknown_finish', 'finish_not_in_card', 'invalid_quantity', 'regional_number_unverified']),
            ],
            type: 'object',
        ))]
        public array $rejected,
    ) {
    }

    public static function fromResult(QuickEntryResult $result): self
    {
        return new self($result->lines, $result->rejected);
    }
}

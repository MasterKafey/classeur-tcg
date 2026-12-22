<?php

declare(strict_types=1);

namespace App\Collection\Presentation\Http;

use OpenApi\Attributes as OA;

/**
 * Documentation of the error body of a refused quick entry (quick_entry_invalid): the common problem body and
 * the pieces of the text that were refused.
 */
#[OA\Schema(required: ['rejected'])]
final readonly class QuickEntryProblemResponse
{
    /**
     * @param list<array{token: string, reason: string}> $rejected
     */
    public function __construct(
        #[OA\Property(
            description: 'The pieces of the text that were not recognised (empty when the text has nothing to add).',
            type: 'array',
            items: new OA\Items(required: ['token', 'reason'], properties: [
                new OA\Property(property: 'token', type: 'string', example: '999 c'),
                new OA\Property(property: 'reason', type: 'string', enum: ['unknown_number', 'unknown_rarity', 'rarity_not_in_card', 'unknown_finish', 'finish_not_in_card', 'invalid_quantity']),
            ], type: 'object'),
        )]
        public array $rejected,
    ) {
    }
}

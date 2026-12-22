<?php

declare(strict_types=1);

namespace App\Shared\Presentation\Http;

use Nelmio\ApiDocBundle\Attribute\Model;
use OpenApi\Attributes as OA;

/**
 * Documentation of the error body (application/problem+json) shared by every endpoint.
 */
#[OA\Schema(required: ['type', 'title', 'status', 'code'])]
final readonly class ProblemResponse
{
    /**
     * @param list<Violation>                            $violations
     * @param list<array{token: string, reason: string}> $rejected
     */
    public function __construct(
        #[OA\Property(example: 'urn:classeur:problem:invalid_token')]
        public string $type,
        public string $title,
        public int $status,
        #[OA\Property(description: 'Stable identifier translated by the web interface.', example: 'invalid_token')]
        public string $code,
        #[OA\Property(type: 'array', items: new OA\Items(ref: new Model(type: Violation::class)))]
        public array $violations = [],
        #[OA\Property(
            description: 'quick_entry_invalid only: the pieces of the text that were not recognised.',
            type: 'array',
            items: new OA\Items(required: ['token', 'reason'], properties: [
                new OA\Property(property: 'token', type: 'string', example: '999 c'),
                new OA\Property(property: 'reason', type: 'string', enum: ['unknown_number', 'unknown_rarity', 'rarity_not_in_card', 'invalid_quantity']),
            ], type: 'object'),
        )]
        public array $rejected = [],
    ) {
    }
}

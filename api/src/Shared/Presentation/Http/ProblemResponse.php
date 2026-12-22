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
     * @param list<Violation> $violations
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
    ) {
    }
}

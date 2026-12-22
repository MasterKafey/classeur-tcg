<?php

declare(strict_types=1);

namespace App\Shared\Presentation\Http;

use Nelmio\ApiDocBundle\Attribute\Model;
use OpenApi\Attributes as OA;

/**
 * Documents an error response of an endpoint (application/problem+json).
 */
#[\Attribute(\Attribute::TARGET_METHOD | \Attribute::TARGET_CLASS | \Attribute::IS_REPEATABLE)]
final class ProblemDoc extends OA\Response
{
    /**
     * @param class-string|null $members a class documenting the members this error adds to the common body (RFC 9457 §3.2)
     */
    public function __construct(int $status, string $description, ?string $members = null)
    {
        $problem = new OA\Schema(ref: new Model(type: ProblemResponse::class));

        parent::__construct(
            response: $status,
            description: $description,
            content: new OA\MediaType(
                mediaType: Problem::CONTENT_TYPE,
                schema: null === $members ? $problem : new OA\Schema(allOf: [$problem, new OA\Schema(ref: new Model(type: $members))]),
            ),
        );
    }
}

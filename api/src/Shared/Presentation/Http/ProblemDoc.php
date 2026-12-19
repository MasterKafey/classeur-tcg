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
    public function __construct(int $status, string $description)
    {
        parent::__construct(
            response: $status,
            description: $description,
            content: new OA\MediaType(
                mediaType: Problem::CONTENT_TYPE,
                schema: new OA\Schema(ref: new Model(type: ProblemResponse::class)),
            ),
        );
    }
}

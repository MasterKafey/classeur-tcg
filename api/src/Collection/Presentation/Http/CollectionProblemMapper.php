<?php

declare(strict_types=1);

namespace App\Collection\Presentation\Http;

use App\Collection\Domain\Exception\FollowLimitReached;
use App\Shared\Presentation\Http\ExceptionProblemMapper;
use App\Shared\Presentation\Http\Problem;
use Symfony\Component\HttpFoundation\JsonResponse;

/**
 * problem+json translation of the Collection exceptions.
 */
final readonly class CollectionProblemMapper implements ExceptionProblemMapper
{
    public function toProblem(\Throwable $error): ?JsonResponse
    {
        return match (true) {
            $error instanceof FollowLimitReached => Problem::response(409, 'follow_limit_reached', 'You follow the maximum number of sets.'),
            default => null,
        };
    }
}

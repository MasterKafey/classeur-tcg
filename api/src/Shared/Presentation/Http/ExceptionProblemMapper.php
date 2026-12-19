<?php

declare(strict_types=1);

namespace App\Shared\Presentation\Http;

use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;
use Symfony\Component\HttpFoundation\JsonResponse;

/**
 * Each bounded context translates its own domain and application exceptions into problem+json
 * responses. The Shared listener collects every mapper, so Shared never depends on a context.
 */
#[AutoconfigureTag(self::TAG)]
interface ExceptionProblemMapper
{
    public const TAG = 'app.exception_problem_mapper';

    /**
     * Returns null when the exception does not belong to this context.
     */
    public function toProblem(\Throwable $error): ?JsonResponse;
}

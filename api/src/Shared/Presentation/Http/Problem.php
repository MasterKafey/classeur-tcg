<?php

declare(strict_types=1);

namespace App\Shared\Presentation\Http;

use Symfony\Component\HttpFoundation\JsonResponse;

/**
 * Builds RFC 9457 "problem+json" responses: {type, title, status, code, violations?}.
 * "code" is the stable identifier the web interface translates.
 */
final class Problem
{
    public const CONTENT_TYPE = 'application/problem+json';

    /**
     * 422 validation_failed with a single violation.
     */
    public static function violation(string $field, string $code): JsonResponse
    {
        return self::response(422, 'validation_failed', 'The request is invalid.', [['field' => $field, 'code' => $code]]);
    }

    /**
     * @param list<array{field: string, code: string}> $violations
     * @param array<string, string>                    $headers
     */
    public static function response(int $status, string $code, string $title, array $violations = [], array $headers = [], ?string $detail = null): JsonResponse
    {
        $body = [
            'type' => 'urn:classeur:problem:'.$code,
            'title' => $title,
            'status' => $status,
            'code' => $code,
        ];
        if ([] !== $violations) {
            $body['violations'] = $violations;
        }
        if (null !== $detail) {
            $body['detail'] = $detail;
        }

        $response = new JsonResponse($body, $status, $headers);
        $response->headers->set('Content-Type', self::CONTENT_TYPE);

        return $response;
    }
}

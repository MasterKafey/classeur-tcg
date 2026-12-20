<?php

declare(strict_types=1);

namespace App\Catalog\Presentation\Http;

use App\Catalog\Domain\Exception\GameNotFound;
use App\Catalog\Domain\Exception\InvalidGameCode;
use App\Catalog\Domain\Exception\InvalidMarketLanguage;
use App\Catalog\Domain\Exception\PrintingNotFound;
use App\Catalog\Domain\Exception\QuickEntryTooLong;
use App\Catalog\Domain\Exception\SetNotFound;
use App\Shared\Presentation\Http\ExceptionProblemMapper;
use App\Shared\Presentation\Http\Problem;
use Symfony\Component\HttpFoundation\JsonResponse;

/**
 * problem+json translation of the Catalog exceptions: an unknown or malformed game or set names nothing.
 */
final readonly class CatalogProblemMapper implements ExceptionProblemMapper
{
    public function toProblem(\Throwable $error): ?JsonResponse
    {
        return match (true) {
            $error instanceof GameNotFound,
            $error instanceof InvalidGameCode,
            $error instanceof SetNotFound => Problem::response(404, 'not_found', 'Not found.'),
            $error instanceof PrintingNotFound => Problem::response(404, 'printing_not_found', 'Printing not found.'),
            $error instanceof InvalidMarketLanguage => Problem::response(422, 'invalid_language', 'The language is not supported.'),
            $error instanceof QuickEntryTooLong => Problem::response(422, 'quick_entry_too_long', 'The quick entry is too long.'),
            default => null,
        };
    }
}

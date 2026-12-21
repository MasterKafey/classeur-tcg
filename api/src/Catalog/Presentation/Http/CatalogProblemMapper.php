<?php

declare(strict_types=1);

namespace App\Catalog\Presentation\Http;

use App\Catalog\Application\Exception\CorrectionNotFound;
use App\Catalog\Application\Exception\CorrectionPending;
use App\Catalog\Application\Exception\SameName;
use App\Catalog\Domain\Exception\CardNotFound;
use App\Catalog\Domain\Exception\CorrectionAlreadyDecided;
use App\Catalog\Domain\Exception\GameNotFound;
use App\Catalog\Domain\Exception\InvalidCorrectionName;
use App\Catalog\Domain\Exception\InvalidGameCode;
use App\Catalog\Domain\Exception\InvalidLocalizedNames;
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
            $error instanceof CardNotFound,
            $error instanceof CorrectionNotFound,
            $error instanceof SetNotFound => Problem::response(404, 'not_found', 'Not found.'),
            $error instanceof PrintingNotFound => Problem::response(404, 'printing_not_found', 'Printing not found.'),
            $error instanceof InvalidMarketLanguage => Problem::response(422, 'invalid_language', 'The language is not supported.'),
            $error instanceof QuickEntryTooLong => Problem::response(422, 'quick_entry_too_long', 'The quick entry is too long.'),
            $error instanceof CorrectionPending => Problem::response(409, 'correction_pending', 'A proposal is already pending for this card and language.'),
            $error instanceof CorrectionAlreadyDecided => Problem::response(409, 'correction_decided', 'The proposal is already decided.'),
            $error instanceof SameName => Problem::response(422, 'same_name', 'The card already has this name.'),
            $error instanceof InvalidCorrectionName => Problem::response(422, 'invalid_name', 'The name is invalid.', [['field' => 'name', 'code' => 'invalid_name']]),
            // The name is checked first: what is left for a card name is an unsupported language.
            $error instanceof InvalidLocalizedNames => Problem::response(422, 'invalid_language', 'The language is not supported.', [['field' => 'language', 'code' => 'invalid_language']]),
            default => null,
        };
    }
}

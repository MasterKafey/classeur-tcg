<?php

declare(strict_types=1);

namespace App\Collection\Presentation\Http;

use App\Collection\Application\Exception\InvalidDays;
use App\Collection\Application\Exception\PublicProfileNotFound;
use App\Collection\Application\Exception\QuickEntryInvalid;
use App\Collection\Domain\Exception\BatchAlreadyUndone;
use App\Collection\Domain\Exception\BatchNotFound;
use App\Collection\Domain\Exception\BatchNotUndoable;
use App\Collection\Domain\Exception\FollowLimitReached;
use App\Collection\Domain\Exception\InvalidDelta;
use App\Collection\Domain\Exception\InvalidLanguage;
use App\Collection\Domain\Exception\NothingToRemove;
use App\Collection\Domain\Exception\PrintingNotFound;
use App\Collection\Domain\Exception\QuantityLimitReached;
use App\Collection\Domain\Exception\RequestIdConflict;
use App\Shared\Presentation\Http\ExceptionProblemMapper;
use App\Shared\Presentation\Http\Problem;
use Symfony\Component\HttpFoundation\JsonResponse;

/**
 * problem+json translation of the Collection exceptions. A batch or printing of another user, or unknown,
 * names nothing (404); a refused quick entry carries its refused pieces in "rejected".
 */
final readonly class CollectionProblemMapper implements ExceptionProblemMapper
{
    public function toProblem(\Throwable $error): ?JsonResponse
    {
        return match (true) {
            $error instanceof FollowLimitReached => Problem::response(409, 'follow_limit_reached', 'You follow the maximum number of sets.'),
            $error instanceof QuickEntryInvalid => Problem::response(
                422,
                'quick_entry_invalid',
                'The quick entry has pieces that were not recognised, or nothing to add.',
                extensions: ['rejected' => $error->rejected],
            ),
            $error instanceof QuantityLimitReached => Problem::response(422, 'quantity_limit_reached', 'A quantity would exceed 99999 copies.'),
            $error instanceof InvalidLanguage => Problem::violation('language', 'invalid_language'),
            $error instanceof InvalidDays => Problem::response(422, 'invalid_days', 'The period must be between 7 and 365 days.'),
            $error instanceof InvalidDelta => Problem::violation('delta', 'invalid_delta'),
            $error instanceof NothingToRemove => Problem::response(409, 'nothing_to_remove', 'There is no copy to remove.'),
            $error instanceof RequestIdConflict => Problem::response(409, 'request_id_conflict', 'The client request identifier was already used by another operation.'),
            $error instanceof BatchAlreadyUndone => Problem::response(409, 'batch_already_undone', 'The batch was already undone.'),
            $error instanceof BatchNotUndoable => Problem::response(409, 'batch_not_undoable', 'An undo or an import batch cannot be undone.'),
            $error instanceof BatchNotFound,
            $error instanceof PrintingNotFound,
            $error instanceof PublicProfileNotFound => Problem::response(404, 'not_found', 'Not found.'),
            default => null,
        };
    }
}

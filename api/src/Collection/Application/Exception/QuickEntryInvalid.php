<?php

declare(strict_types=1);

namespace App\Collection\Application\Exception;

use App\Shared\Domain\DomainException;

/**
 * A quick entry with at least one piece that was not recognised, or with nothing to add: nothing is applied.
 * The pieces refused by the reading of the text are carried for the answer.
 */
final class QuickEntryInvalid extends DomainException
{
    /**
     * @param list<array{token: string, reason: string}> $rejected
     */
    public function __construct(public readonly array $rejected)
    {
        parent::__construct('The quick entry has pieces that were not recognised, or nothing to add.');
    }
}

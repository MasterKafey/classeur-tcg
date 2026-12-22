<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Persistence;

use Doctrine\DBAL\Exception\UniqueConstraintViolationException;

/**
 * Which unique constraint a violation is about. PostgreSQL names it, quoted, in the primary message of the error
 * ("... unique constraint "name"", or « name » on a French server): the first quoted identifier is read and
 * compared as a whole, so that a value of the detail line or a longer name sharing a prefix cannot match.
 */
final class UniqueConstraint
{
    public static function nameOf(UniqueConstraintViolationException $violation): ?string
    {
        $message = ($violation->getPrevious() ?? $violation)->getMessage();
        $primary = strtok($message, "\n");
        if (false === $primary || 1 !== preg_match('/(?:"([^"]+)"|«\s*([^»\s]+)\s*»)/u', $primary, $matches, \PREG_UNMATCHED_AS_NULL)) {
            return null;
        }

        return $matches[1] ?? $matches[2];
    }

    public static function is(UniqueConstraintViolationException $violation, string $name): bool
    {
        return $name === self::nameOf($violation);
    }
}

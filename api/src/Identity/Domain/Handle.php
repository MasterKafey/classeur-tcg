<?php

declare(strict_types=1);

namespace App\Identity\Domain;

use App\Identity\Domain\Exception\InvalidHandle;

/**
 * The public, unique name of an account in its profile address (/u/{handle}): lowercase ASCII letters,
 * digits and single inner dashes.
 */
final readonly class Handle
{
    public const MIN_LENGTH = 3;
    public const MAX_LENGTH = 30;

    /** Words taken by the site's own addresses or that would impersonate it. */
    public const RESERVED = ['admin', 'api', 'compte', 'extensions', 'connexion', 'inscription', 'u', 'moi', 'classeur', 'aide', 'support'];

    // "D": "$" must not accept a trailing newline.
    private const PATTERN = '/^[a-z0-9](?:[a-z0-9-]*[a-z0-9])?$/D';

    private function __construct(private string $value)
    {
    }

    /**
     * @throws InvalidHandle
     */
    public static function fromString(string $value): self
    {
        $length = \strlen($value);

        if ($length < self::MIN_LENGTH
            || $length > self::MAX_LENGTH
            || 1 !== preg_match(self::PATTERN, $value)
            || str_contains($value, '--')
            || \in_array($value, self::RESERVED, true)
        ) {
            throw new InvalidHandle();
        }

        return new self($value);
    }

    /**
     * A handle read back from storage, where it was valid when written: not checked again, so that a rule added
     * later (a newly reserved word) cannot make an existing account unloadable. Never for input.
     */
    public static function fromStorage(string $value): self
    {
        return new self($value);
    }

    public function toString(): string
    {
        return $this->value;
    }

    public function equals(self $other): bool
    {
        return $this->value === $other->value;
    }
}

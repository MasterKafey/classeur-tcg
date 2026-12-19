<?php

declare(strict_types=1);

namespace App\Identity\Domain;

use App\Identity\Domain\Exception\InvalidPassword;

final readonly class PlainPassword
{
    private const MIN_LENGTH = 10;
    private const MAX_LENGTH = 4096;

    private function __construct(
        #[\SensitiveParameter]
        private string $value,
    ) {
    }

    public static function fromString(#[\SensitiveParameter] string $value): self
    {
        // At least 10 characters; at most 4096 characters and 4096 bytes (the limit of the password hasher).
        $length = mb_strlen($value);

        if ($length < self::MIN_LENGTH || $length > self::MAX_LENGTH || \strlen($value) > self::MAX_LENGTH) {
            throw new InvalidPassword();
        }

        return new self($value);
    }

    public function toString(): string
    {
        return $this->value;
    }
}

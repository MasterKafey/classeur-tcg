<?php

declare(strict_types=1);

namespace App\Identity\Domain;

use App\Identity\Domain\Exception\InvalidDisplayName;

final readonly class DisplayName
{
    private const MIN_LENGTH = 2;
    private const MAX_LENGTH = 40;

    private function __construct(private string $value)
    {
    }

    public static function fromString(string $value): self
    {
        $trimmed = trim($value);
        $length = mb_strlen($trimmed);

        if ($length < self::MIN_LENGTH || $length > self::MAX_LENGTH) {
            throw new InvalidDisplayName();
        }

        return new self($trimmed);
    }

    public function toString(): string
    {
        return $this->value;
    }
}

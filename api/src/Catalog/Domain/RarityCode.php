<?php

declare(strict_types=1);

namespace App\Catalog\Domain;

use App\Catalog\Domain\Exception\InvalidRarityCode;

/**
 * Either a code known to a game's rules (C, SR, ...) or one generated for a rarity
 * the source mentions but the rules do not know (X-<slug>).
 */
final readonly class RarityCode
{
    private const PATTERN = '/\A(?:[A-Z]{1,5}|X-[a-z0-9-]{1,40})\z/';

    private function __construct(private string $value)
    {
    }

    public static function fromString(string $value): self
    {
        if (1 !== preg_match(self::PATTERN, $value)) {
            throw new InvalidRarityCode();
        }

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

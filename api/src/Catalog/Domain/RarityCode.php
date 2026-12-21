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
    private const SLUG_MAX_LENGTH = 40;
    /** 31 characters of slug, "-" and 8 of hash: 40 in all. */
    private const SLUG_CUT_LENGTH = 31;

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

    /**
     * The generated code of a rarity the rules do not know: the slug of its label. Beyond 40 characters the slug
     * is cut to 31, then "-" and the first 8 hexadecimal characters of the sha256 of the label, so that two long
     * labels sharing their first 40 characters stay apart. Null when the label has nothing to make a slug of.
     */
    public static function generatedFrom(string $label): ?self
    {
        $slug = trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower($label)), '-');
        if ('' === $slug) {
            return null;
        }
        if (\strlen($slug) > self::SLUG_MAX_LENGTH) {
            $slug = rtrim(substr($slug, 0, self::SLUG_CUT_LENGTH), '-').'-'.substr(hash('sha256', $label), 0, 8);
        }

        return self::fromString('X-'.$slug);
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

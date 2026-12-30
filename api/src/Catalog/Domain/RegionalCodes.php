<?php

declare(strict_types=1);

namespace App\Catalog\Domain;

use App\Catalog\Domain\Exception\InvalidRegionalCodes;

/**
 * The codes a set is printed with in other regions when they differ from its own: the first European printings of
 * Yu-Gi-Oh! use their own prefixes ("LDD-F001" in French for LOB-001). Region => code, without the language letter.
 * Regions are two lower-case letters; the known ones come first, in a stable order, the others after them.
 */
final readonly class RegionalCodes
{
    /** Display order of the known regions: French first (the language of the site). */
    private const ORDER = ['fr', 'de', 'it', 'es', 'pt', 'eu'];
    /** The bounds of a set code (catalog_set.code). */
    private const CODE = '/\A[A-Z0-9-]{1,12}\z/';
    private const REGION = '/\A[a-z]{2}\z/';

    /**
     * @param array<string, string> $codes
     */
    private function __construct(private array $codes)
    {
    }

    public static function none(): self
    {
        return new self([]);
    }

    /**
     * Blank codes are dropped.
     *
     * @param array<string, string> $codes region => code
     *
     * @throws InvalidRegionalCodes on a region that is not two lower-case letters, or a code unfit for a set code
     */
    public static function fromArray(array $codes): self
    {
        $kept = [];
        foreach ($codes as $region => $code) {
            $region = (string) $region;
            $code = mb_strtoupper(trim($code));
            if ('' === $code) {
                continue;
            }
            if (1 !== preg_match(self::REGION, $region) || 1 !== preg_match(self::CODE, $code)) {
                throw new InvalidRegionalCodes();
            }
            $kept[$region] = $code;
        }

        uksort($kept, static function (string $a, string $b): int {
            $rank = static fn (string $region): int => false === ($i = array_search($region, self::ORDER, true)) ? \count(self::ORDER) : $i;

            return [$rank($a), $a] <=> [$rank($b), $b];
        });

        return new self($kept);
    }

    /** The same codes without those equal to $code (the set's own code). */
    public function without(string $code): self
    {
        $code = mb_strtoupper(trim($code));

        return new self(array_filter($this->codes, static fn (string $kept): bool => $kept !== $code));
    }

    public function codeFor(string $region): ?string
    {
        return $this->codes[$region] ?? null;
    }

    /** @return list<string> each code once, in the order of the regions */
    public function distinctCodes(): array
    {
        return array_values(array_unique(array_values($this->codes)));
    }

    public function isEmpty(): bool
    {
        return [] === $this->codes;
    }

    public function equals(self $other): bool
    {
        return $this->codes === $other->codes;
    }

    /** @return array<string, string> region => code */
    public function toArray(): array
    {
        return $this->codes;
    }
}

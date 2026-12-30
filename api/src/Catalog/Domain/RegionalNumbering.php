<?php

declare(strict_types=1);

namespace App\Catalog\Domain;

use App\Catalog\Domain\Exception\InvalidRegionalCodes;

/**
 * The card numbers of a set as printed in other regions, when the numbering differs: the French "LDD-F002" is
 * LOB-004. Each regional prefix (code and language letter, "LDD-F") maps its numbers to the set's own numbers.
 * Only verified pairs are kept: a regional number missing here has no known counterpart.
 */
final readonly class RegionalNumbering
{
    private const PREFIX = '/\A[A-Z0-9]{1,12}-[A-Z]{0,2}\z/';
    private const NUMBER = '/\A[A-Z0-9]{1,8}\z/';

    /**
     * @param array<string, array<string, string>> $numbers
     */
    private function __construct(private array $numbers)
    {
    }

    public static function none(): self
    {
        return new self([]);
    }

    /**
     * A prefix without any number is dropped.
     *
     * @param array<string, array<string, string>> $numbers prefix => (regional number => number of the set)
     *
     * @throws InvalidRegionalCodes on a prefix or a number of an unexpected shape
     */
    public static function fromArray(array $numbers): self
    {
        $kept = [];
        foreach ($numbers as $prefix => $pairs) {
            $prefix = mb_strtoupper(trim((string) $prefix));
            if (1 !== preg_match(self::PREFIX, $prefix)) {
                throw new InvalidRegionalCodes();
            }
            $map = [];
            foreach ($pairs as $regional => $number) {
                $regional = mb_strtoupper(trim((string) $regional));
                $number = trim($number);
                if (1 !== preg_match(self::NUMBER, $regional) || 1 !== preg_match(self::NUMBER, mb_strtoupper($number))) {
                    throw new InvalidRegionalCodes();
                }
                $map[$regional] = $number;
            }
            if ([] === $map) {
                continue;
            }
            ksort($map, \SORT_STRING);
            $kept[$prefix] = $map;
        }
        ksort($kept, \SORT_STRING);

        return new self($kept);
    }

    public function has(string $prefix): bool
    {
        return isset($this->numbers[mb_strtoupper($prefix)]);
    }

    /** The set's own number of a regional number; null when the pair is not known. */
    public function numberFor(string $prefix, string $regionalNumber): ?string
    {
        return $this->numbers[mb_strtoupper($prefix)][mb_strtoupper($regionalNumber)] ?? null;
    }

    public function isEmpty(): bool
    {
        return [] === $this->numbers;
    }

    public function equals(self $other): bool
    {
        return $this->numbers === $other->numbers;
    }

    /** @return array<string, array<string, string>> prefix => (regional number => number of the set) */
    public function toArray(): array
    {
        return $this->numbers;
    }
}

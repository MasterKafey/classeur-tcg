<?php

declare(strict_types=1);

namespace App\Catalog\Domain\QuickEntry;

use App\Catalog\Domain\Finish;
use App\Catalog\Domain\Rarity;
use App\Catalog\Domain\RarityCode;
use App\Catalog\Domain\RegionalNumbering;

/**
 * What a quick entry is read against: the versions of each card number of a set and the rarities of its game, and to
 * read the numbers printed with a code ("LDD-F001"), the set's code, its regional codes and their verified numbering.
 */
final readonly class QuickEntrySet
{
    /**
     * @param array<string, list<RarityCode>>            $raritiesByNumber versions of each number, sorted by rarity order
     * @param list<Rarity>                               $rarities         rarities of the game, in any order
     * @param array<string, array<string, list<Finish>>> $finishesByNumber finishes of each version, by number then rarity code (Finish values)
     * @param list<string>                               $regionalCodes    codes of the set in other regions (upper case)
     */
    public function __construct(
        private array $raritiesByNumber,
        public array $rarities,
        private array $finishesByNumber = [],
        private string $code = '',
        private array $regionalCodes = [],
        private ?RegionalNumbering $regionalNumbering = null,
    ) {
    }

    /** The code of the set as printed on its cards, '' when unknown. */
    public function printedCode(): string
    {
        return $this->code;
    }

    /**
     * The set's number of a number printed with a code: "LDD-F001" is $code "LDD", $language "F", $number "001".
     * A number a verified regional numbering maps goes through it; the set's own code, alone or with a two-letter
     * language ("LOB-001", "LOB-EN001", "PHNI-FR001"), keeps the number. A single language letter is an early European
     * printing ("WC4-F002"): it is the European card of the set when the catalogue keeps one under that number
     * ("E002"). Any other number of a prefix of this set has no verified counterpart.
     *
     * @return string|RejectionReason|null the number (maybe unknown to the set), RegionalNumberUnverified, or null
     *                                     when the code is not this set's
     */
    public function numberOfPrintedCode(string $code, string $language, string $number): string|RejectionReason|null
    {
        $code = mb_strtoupper($code);
        $prefix = $code.'-'.mb_strtoupper($language);
        $mapped = ($this->regionalNumbering ?? RegionalNumbering::none())->numberFor($prefix, $number);
        if (null !== $mapped) {
            return $mapped;
        }

        $own = '' !== $this->code && mb_strtoupper($this->code) === $code;
        if (!$own && !\in_array($code, $this->regionalCodes, true)) {
            return null;
        }
        if (1 !== \strlen($language)) {
            return $own ? $number : RejectionReason::RegionalNumberUnverified;
        }
        // The European cards of the set, when the catalogue keeps them apart ("E002", see YgoProDeckSource).
        if ($this->hasNumber('E'.$number)) {
            return 'E'.$number;
        }

        return RejectionReason::RegionalNumberUnverified;
    }

    public function hasNumber(string $number): bool
    {
        return \array_key_exists($number, $this->raritiesByNumber);
    }

    /** The set's own spelling of a number typed in any case ("clb-662" -> "CLB-662"), null when the set has none. */
    public function numberMatching(string $typed): ?string
    {
        if ($this->hasNumber($typed)) {
            return $typed;
        }
        $lower = mb_strtolower($typed);
        foreach (array_keys($this->raritiesByNumber) as $number) {
            if (mb_strtolower((string) $number) === $lower) {
                return (string) $number;
            }
        }

        return null;
    }

    /** @return list<RarityCode> the versions of the number, the most common first; none for an unknown number */
    public function raritiesOf(string $number): array
    {
        return $this->raritiesByNumber[$number] ?? [];
    }

    /** @return list<Finish> the finishes of one version, normal first; none for an unknown version */
    public function finishesOf(string $number, RarityCode $rarity): array
    {
        return $this->finishesByNumber[$number][$rarity->toString()] ?? [];
    }
}

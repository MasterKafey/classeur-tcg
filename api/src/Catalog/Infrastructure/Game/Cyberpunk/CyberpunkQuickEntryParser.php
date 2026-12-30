<?php

declare(strict_types=1);

namespace App\Catalog\Infrastructure\Game\Cyberpunk;

use App\Catalog\Domain\Finish;
use App\Catalog\Domain\QuickEntry\QuickEntryParse;
use App\Catalog\Domain\QuickEntry\QuickEntrySet;
use App\Catalog\Infrastructure\Game\NumberFirstQuickEntryParser;

/**
 * Reads quick-entry text such as "1 b, 7*2 + 5a": a card number (case and leading zeros free, also around a leading
 * or trailing letter: "7" -> "007", "5a" -> "005A", "b2" -> "B002"), an optional "b" or "beta" and an optional
 * quantity. The number is looked up first, so "5b" is the card 005B and "1b" the Beta of 001 when no 001B exists.
 * The number may follow the set's code, with or without its trailing digits, as promos print it ("PRM-005" on PRM01),
 * then a hyphen, a space or nothing. The code of another set leaves the number unknown.
 */
final class CyberpunkQuickEntryParser
{
    public const SEPARATORS = NumberFirstQuickEntryParser::SEPARATORS;
    private const FINISHES = ['b' => Finish::Beta, 'beta' => Finish::Beta];
    private const LETTERED_NUMBER = '/^([a-z]*)(\d+)([a-z]*)$/';

    public function parse(string $text, QuickEntrySet $set): QuickEntryParse
    {
        return (new NumberFirstQuickEntryParser(self::FINISHES, self::numberMatching(...)))->parse($text, $set);
    }

    /** The set's own spelling of a typed number, alone or after the code of the set. */
    private static function numberMatching(string $typed, QuickEntrySet $set): ?string
    {
        $number = self::bareNumberMatching($typed, $set);
        if (null !== $number) {
            return $number;
        }
        $code = mb_strtolower($set->printedCode());
        // The shortest first: "PRM011" is the number 011 after "PRM", not 1 after "PRM01".
        $prefixes = array_filter([rtrim($code, '0123456789'), $code]);
        // A code typed alone names no card ("PRM01" is not "PRM" then 01).
        if (\in_array($typed, $prefixes, true)) {
            return null;
        }
        foreach ($prefixes as $prefix) {
            if (str_starts_with($typed, $prefix)) {
                $number = self::bareNumberMatching((string) preg_replace('/^[\s-]?/u', '', substr($typed, \strlen($prefix))), $set);
                if (null !== $number) {
                    return $number;
                }
            }
        }

        return null;
    }

    /** The set's own spelling of a number: as typed, else its digits padded between its letters. */
    private static function bareNumberMatching(string $typed, QuickEntrySet $set): ?string
    {
        $number = $set->numberMatching($typed);
        if (null !== $number || 1 !== preg_match(self::LETTERED_NUMBER, $typed, $m)) {
            return $number;
        }
        foreach (NumberFirstQuickEntryParser::zeroPaddings($m[2]) as $digits) {
            $number = $set->numberMatching($m[1].$digits.$m[3]);
            if (null !== $number) {
                return $number;
            }
        }

        return null;
    }
}

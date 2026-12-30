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

    /** The set's own spelling of a typed number: as typed, else its digits padded between its letters. */
    private static function numberMatching(string $typed, QuickEntrySet $set): ?string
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

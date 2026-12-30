<?php

declare(strict_types=1);

namespace App\Catalog\Infrastructure\Game\Pokemon;

use App\Catalog\Domain\Finish;
use App\Catalog\Domain\QuickEntry\QuickEntryParse;
use App\Catalog\Domain\QuickEntry\QuickEntrySet;
use App\Catalog\Infrastructure\Game\NumberFirstQuickEntryParser;

/**
 * Reads quick-entry text such as "003*2 + 2 pb + tg01 r": a collector number (leading zeros and case free), an
 * optional finish (r, h, pb, mb, c or the full word) and an optional quantity. The base finish is the default.
 */
final class PokemonQuickEntryParser
{
    /** Separators of the pieces, those of Magic. */
    public const SEPARATORS = NumberFirstQuickEntryParser::SEPARATORS;
    private const FINISHES = [
        'r' => Finish::Reverse, 'reverse' => Finish::Reverse,
        'h' => Finish::Holo, 'holo' => Finish::Holo,
        'pb' => Finish::Pokeball, 'pokeball' => Finish::Pokeball,
        'mb' => Finish::Masterball, 'masterball' => Finish::Masterball,
        'c' => Finish::Cosmos, 'cosmos' => Finish::Cosmos,
    ];

    public function parse(string $text, QuickEntrySet $set): QuickEntryParse
    {
        return (new NumberFirstQuickEntryParser(self::FINISHES, self::numberMatching(...)))->parse($text, $set);
    }

    /** The set's own spelling of a typed number, whatever its case and leading zeros ("1" -> "001", "tg01" -> "TG01"). */
    private static function numberMatching(string $typed, QuickEntrySet $set): ?string
    {
        foreach (NumberFirstQuickEntryParser::zeroPaddings($typed) as $candidate) {
            $number = $set->numberMatching($candidate);
            if (null !== $number) {
                return $number;
            }
        }

        return null;
    }
}

<?php

declare(strict_types=1);

namespace App\Catalog\Application;

use App\Catalog\Application\Command\SyncSetListHandler;
use App\Catalog\Domain\GameCode;
use App\Catalog\Domain\Port\OnDemandSet;
use App\Catalog\Domain\Port\SetRepository;
use App\Catalog\Domain\Set;
use App\Catalog\Domain\SetOrigin;

/**
 * What a set offered by an on-demand source must be to be added, and which set of the catalogue it already is.
 */
final class OnDemandSetRules
{
    /** A set listing more numbers than this is refused: no real set comes close, a page that does is not one. */
    public const MAX_CARDS = 1000;

    /** A longer query names no set (the source is never asked). */
    public const MAX_QUERY_LENGTH = 150;

    public const TOO_MANY_CARDS = 'too_many_cards';
    public const NO_CARDS = 'no_cards';
    public const UNFIT_CODE = 'unfit_code';
    public const EXISTS = 'exists';

    /** Regions of the usual English cards: a set of theirs is stored under its printed code. */
    public const ENGLISH_REGIONS = ['EN', 'NA', 'EU', 'OC', 'AU'];

    /** Counters tried after the first storage code, before giving up. */
    private const MAX_COUNTER = 99;

    /** Why the set cannot be added whatever the catalogue holds; null when it can. */
    public static function refusal(OnDemandSet $set): ?string
    {
        return match (true) {
            $set->cardCount > self::MAX_CARDS => self::TOO_MANY_CARDS,
            $set->cardCount < 1 => self::NO_CARDS,
            1 !== preg_match(SyncSetListHandler::STORABLE_CODE, mb_strtoupper(trim($set->code))) => self::UNFIT_CODE,
            default => null,
        };
    }

    /**
     * The set of the catalogue the offered set already is: the one added from the same reference, else a set of the
     * game's own source with the same code and the same name (case, accents and punctuation aside). A set of the
     * game's source sharing the code under another name is another set (TKN4 names many promotional sets).
     */
    public static function existing(SetRepository $sets, GameCode $game, SetOrigin $origin, OnDemandSet $set): ?Set
    {
        $added = $sets->findByOriginRef($game, $origin, $set->reference);
        if (null !== $added) {
            return $added;
        }

        $sameCode = $sets->findByCode($game, $set->code);
        if (null !== $sameCode && $sameCode->comesFromGameSource() && self::sameName($sameCode->name(), $set->name)) {
            return $sameCode;
        }

        return null;
    }

    /**
     * The codes a set added on demand may be stored under, in order, each fit for storage. A set of non-English cards
     * is stored with its region from the start (SK2-JP, then SK2-JP-2...), so that the set its game's source may list
     * some day under the printed code (SK2) never meets it; an English set under its printed code (TKN3), then with a
     * counter (TKN3-2...). The printed code stays for display and quick entry.
     *
     * @return list<string>
     */
    public static function storageCodes(string $printed, ?string $region): array
    {
        $printed = mb_strtoupper(trim($printed));
        $region = mb_strtoupper(trim($region ?? ''));
        $base = $printed;
        if ('' !== $region && !\in_array($region, self::ENGLISH_REGIONS, true)) {
            $regional = $printed.'-'.$region;
            $base = self::storable($regional) ? $regional : null;
        }

        $codes = null === $base ? [] : [$base];
        for ($counter = 2; $counter <= self::MAX_COUNTER; ++$counter) {
            $codes[] = ($base ?? $printed).'-'.$counter;
        }

        return array_values(array_filter($codes, self::storable(...)));
    }

    private static function storable(string $code): bool
    {
        return 1 === preg_match(SyncSetListHandler::STORABLE_CODE, $code);
    }

    private static function sameName(string $a, string $b): bool
    {
        $key = static function (string $name): string {
            $ascii = transliterator_transliterate('Any-Latin; Latin-ASCII; Lower()', $name);

            return (string) preg_replace('/[^a-z0-9]/', '', false === $ascii ? mb_strtolower($name) : $ascii);
        };

        return $key($a) === $key($b);
    }
}

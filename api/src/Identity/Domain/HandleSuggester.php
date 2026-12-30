<?php

declare(strict_types=1);

namespace App\Identity\Domain;

use App\Identity\Domain\Exception\InvalidHandle;

/**
 * Derives the initial handle of an account from its display name. Registration and the migration of the
 * existing accounts both use it, so that the same name always gives the same handle.
 */
final class HandleSuggester
{
    public const FALLBACK = 'collectionneur';

    private const MAX_SUFFIX_LENGTH = 10;
    private const RANDOM_SUFFIX_LENGTH = 6;

    /**
     * The display name transliterated to lowercase ASCII, every other character turned into a dash, dashes
     * merged and trimmed, cut to 30 characters. A result too short or reserved gives the fallback.
     */
    public static function base(string $displayName): string
    {
        $latin = \Transliterator::create('Any-Latin; Latin-ASCII; Lower()')?->transliterate($displayName);
        if (!\is_string($latin)) {
            // Not valid UTF-8.
            return self::FALLBACK;
        }

        $slug = trim(preg_replace('/[^a-z0-9]+/', '-', strtolower($latin)) ?? '', '-');
        $slug = rtrim(substr($slug, 0, Handle::MAX_LENGTH), '-');

        try {
            return Handle::fromString($slug)->toString();
        } catch (InvalidHandle) {
            return self::FALLBACK;
        }
    }

    /**
     * The candidates of a base when it is taken: rank 1 is the base itself, then "base-2", "base-3"... The base
     * is cut so that the suffix fits in 30 characters.
     *
     * @param positive-int $rank
     */
    public static function candidate(string $base, int $rank): string
    {
        if (1 === $rank) {
            return $base;
        }

        $suffix = '-'.$rank;

        return rtrim(substr($base, 0, Handle::MAX_LENGTH - \strlen($suffix)), '-').$suffix;
    }

    /**
     * A prefix shared by the base and all its candidates (suffixes up to 10 characters, so ranks below a billion):
     * the taken handles that matter are among those starting with it.
     */
    public static function familyPrefix(string $base): string
    {
        return rtrim(substr($base, 0, Handle::MAX_LENGTH - self::MAX_SUFFIX_LENGTH), '-');
    }

    /**
     * The candidate of smallest rank that is not taken.
     *
     * @param list<string> $taken handles in use, at least those starting with familyPrefix($base)
     */
    public static function firstFree(string $base, array $taken): string
    {
        $taken = array_flip($taken);
        $rank = 1;
        while (isset($taken[self::candidate($base, $rank)])) {
            ++$rank;
        }

        return self::candidate($base, $rank);
    }

    /**
     * Last resort when the numbered candidates keep being taken by concurrent registrations: the base (cut to
     * fit) followed by a dash and six random lowercase letters or digits.
     */
    public static function randomCandidate(string $base): string
    {
        $alphabet = 'abcdefghijklmnopqrstuvwxyz0123456789';
        $suffix = '-';
        for ($i = 0; $i < self::RANDOM_SUFFIX_LENGTH; ++$i) {
            $suffix .= $alphabet[random_int(0, \strlen($alphabet) - 1)];
        }

        return rtrim(substr($base, 0, Handle::MAX_LENGTH - \strlen($suffix)), '-').$suffix;
    }
}

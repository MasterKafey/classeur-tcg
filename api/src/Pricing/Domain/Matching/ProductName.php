<?php

declare(strict_types=1);

namespace App\Pricing\Domain\Matching;

/**
 * How a card name is compared to a Cardmarket product name: case ignored, and everything but letters and digits
 * (hyphens, punctuation, spaces) removed, so "Hyper Rank-Up-Magic" and "Hyper-Rank-Up-Magic" are the same name.
 * Accented letters are kept (lowered), never stripped.
 *
 * The DBAL repository applies the same rule in SQL (DbalMarketProductRepository::KEY_SQL): keep both in step. They are
 * not exactly equal: PostgreSQL's [:alnum:] and PCRE's \p{L}\p{N} disagree on some characters (a vulgar fraction such
 * as "½" is a number for PCRE, not for every PostgreSQL locale), so such names may group differently in memory and in SQL.
 *
 * Never use it where names may differ only by punctuation: Pokémon "Unown [!]" and "Unown [?]" share the key "unown".
 * The name-based strategies (NameAndOrderMatcher, NameGroupMatcher) are the only users; the exact-id matcher does not
 * compare names.
 */
final class ProductName
{
    /** @return string empty for a name without any letter or digit, which then matches no other name */
    public static function key(string $name): string
    {
        return (string) preg_replace('/[^\p{L}\p{N}]+/u', '', mb_strtolower($name, 'UTF-8'));
    }

    public static function same(string $a, string $b): bool
    {
        $key = self::key($a);

        return '' !== $key && $key === self::key($b);
    }
}

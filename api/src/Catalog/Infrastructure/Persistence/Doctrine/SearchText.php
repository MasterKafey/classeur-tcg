<?php

declare(strict_types=1);

namespace App\Catalog\Infrastructure\Persistence\Doctrine;

/**
 * How set names, codes and search queries are compared: lower case, no accents, letters and digits only
 * ("Legend of Blue-Eyes" and "legend of blue eyes" match each other, so do "Tempête" and "tempete").
 * Version20261231200000 computed the same forms in SQL for the sets already there.
 */
final class SearchText
{
    public static function normalize(string $text): string
    {
        $text = mb_strtolower($text);
        $decomposed = \Normalizer::normalize($text, \Normalizer::FORM_D);
        $unaccented = preg_replace('/[\x{0300}-\x{036f}]+/u', '', \is_string($decomposed) ? $decomposed : $text) ?? '';

        return preg_replace('/[^\p{L}\p{N}]+/u', '', strtr($unaccented, ['œ' => 'oe', 'æ' => 'ae'])) ?? '';
    }

    /**
     * A set code, normalised and without the leading zeros of its numbers: SD06 and SD6 are the same key.
     */
    public static function codeKey(string $code): string
    {
        return preg_replace('/(?<!\d)0+(?=\d)/', '', self::normalize($code)) ?? '';
    }

    /**
     * The keys of several codes in one text, each between spaces (" ldd ldb "): "% ldd %" finds an exact key, "% ld%"
     * a key starting with "ld". Empty without any code.
     *
     * @param list<string> $codes
     */
    public static function aliasKeys(array $codes): string
    {
        $keys = array_values(array_unique(array_filter(array_map(self::codeKey(...), $codes), static fn (string $key): bool => '' !== $key)));

        return [] === $keys ? '' : ' '.implode(' ', $keys).' ';
    }
}

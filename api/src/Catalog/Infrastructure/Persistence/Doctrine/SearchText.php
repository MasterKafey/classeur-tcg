<?php

declare(strict_types=1);

namespace App\Catalog\Infrastructure\Persistence\Doctrine;

/**
 * How set names and search queries are compared: lower case, letters and digits only
 * ("Legend of Blue-Eyes" and "legend of blue eyes" match each other).
 */
final class SearchText
{
    public static function normalize(string $text): string
    {
        return preg_replace('/[^\p{L}\p{N}]+/u', '', mb_strtolower($text)) ?? '';
    }
}

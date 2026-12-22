<?php

declare(strict_types=1);

namespace App\Catalog\Infrastructure\Game\YuGiOh;

/**
 * Rarity codes of the Classeur => rarity in the Yugipedia file names, and whether the "-EA" (Extended Art)
 * suffix is required (true) or forbidden (false).
 */
final class YugipediaRarity
{
    private const MAPPING = [
        'C' => ['C', false],
        'R' => ['R', false],
        'SR' => ['SR', false],
        'UR' => ['UR', false],
        'EA' => ['UR', true],
        'UTR' => ['UtR', false],
        'SCR' => ['ScR', false],
        'GR' => ['GR', false],
        'PRSR' => ['PScR', false],
        'PSCR' => ['PlScR', false],
        'QCSR' => ['QCScR', false],
        'CR' => ['CR', false],
        'STR' => ['StR', false],
        'GMR' => ['GMR', false],
    ];

    /** @return array{rarity: string, extendedArt: bool}|null null for a code Yugipedia has no files for */
    public static function forCode(string $code): ?array
    {
        $entry = self::MAPPING[$code] ?? null;

        return null === $entry ? null : ['rarity' => $entry[0], 'extendedArt' => $entry[1]];
    }
}

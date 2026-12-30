<?php

declare(strict_types=1);

namespace App\Catalog\Infrastructure\Game\YuGiOh;

/**
 * Reads what adding a set from Yugipedia needs in its wikitext: whether a page is a set page or a disambiguation
 * page, the sets a disambiguation page lists, the regions of a set's card lists, the entries of its card lists
 * ("{{Set list|rarities=Common| SK2-001; Blue-Eyes White Dragon; Ultra Rare // description::...}}") and the files of
 * its galleries (the names Yugipedia's Set gallery module gives them, or those of an old raw "<gallery>").
 * Pure functions, no network.
 */
final class YugipediaSetWikitext
{
    /** A card code: "SK2-001", "TKN3-EN001", "LOB-E001". */
    private const CODE = '/\A[A-Za-z0-9]+-[A-Za-z0-9]+\z/';

    /** Full names of the rarities Yugipedia abbreviates (Module:Data), lower case. */
    private const RARITIES = [
        'c' => 'Common',
        'sp' => 'Short Print',
        'ssp' => 'Super Short Print',
        'r' => 'Rare',
        'sr' => 'Super Rare',
        'ur' => 'Ultra Rare',
        'utr' => 'Ultimate Rare',
        'scr' => 'Secret Rare',
        'uscr' => 'Ultra Secret Rare',
        'exscr' => 'Extra Secret Rare',
        '20scr' => '20th Secret Rare',
        'qcscr' => 'Quarter Century Secret Rare',
        '10000scr' => '10000 Secret Rare',
        'gr' => 'Ghost Rare',
        'hgr' => 'Holographic Rare',
        'pscr' => 'Prismatic Secret Rare',
        'plscr' => 'Platinum Secret Rare',
        'plr' => 'Platinum Rare',
        'gur' => 'Gold Rare',
        'gscr' => 'Gold Secret Rare',
        'ggr' => 'Ghost/Gold Rare',
        'pgr' => 'Premium Gold Rare',
        'pr' => 'Parallel Rare',
        'npr' => 'Normal Parallel Rare',
        'spr' => 'Super Parallel Rare',
        'upr' => 'Ultra Parallel Rare',
        'scpr' => 'Secret Parallel Rare',
        'sfr' => 'Starfoil Rare',
        'shr' => 'Shatterfoil Rare',
        'msr' => 'Mosaic Rare',
        'cr' => "Collector's Rare",
        'str' => 'Starlight Rare',
        'kcr' => 'Kaiba Corporation Rare',
        'kcc' => 'Kaiba Corporation Common',
        'mlr' => 'Millennium Rare',
        'mlsr' => 'Millennium Super Rare',
        'mlur' => 'Millennium Ultra Rare',
        'mlscr' => 'Millennium Secret Rare',
        'mlgr' => 'Millennium Gold Rare',
        'dnpr' => 'Duel Terminal Normal Parallel Rare',
        'drpr' => 'Duel Terminal Rare Parallel Rare',
        'dspr' => 'Duel Terminal Super Parallel Rare',
        'dupr' => 'Duel Terminal Ultra Parallel Rare',
        'dscpr' => 'Duel Terminal Secret Parallel Rare',
    ];

    /** Characters Yugipedia drops from a card name in its file names (Module:Card image name). */
    private const IMAGE_NAME_DROPPED = '/[ #,.:\'"?!&@%=\[\]<>\/☆★・-]/u';

    public static function isSetPage(string $wikitext): bool
    {
        return [] !== YugipediaWikitext::infobox($wikitext, 'Infobox set');
    }

    public static function isDisambiguation(string $wikitext): bool
    {
        return 1 === preg_match('/\{\{\s*Disambiguation\s*[|}]/iu', $wikitext);
    }

    /**
     * The pages a disambiguation page lists: the first link of each "*" line, before a "See also" section, other
     * disambiguation pages and other namespaces left out, each once, in order.
     *
     * @return list<string>
     */
    public static function disambiguationLinks(string $wikitext): array
    {
        $links = [];
        foreach (preg_split('/\R/u', self::withoutComments($wikitext)) ?: [] as $line) {
            if (1 === preg_match('/\A\s*==+\s*See also/iu', $line)) {
                break;
            }
            if (1 !== preg_match('/\A\s*\*.*?\[\[([^\]|#]+)(?:[|#][^\]]*)?\]\]/u', $line, $m)) {
                continue;
            }
            $target = trim(str_replace('_', ' ', $m[1]));
            if ('' === $target || str_contains($target, ':') || str_contains(mb_strtolower($target), '(disambiguation)')) {
                continue;
            }
            $links[$target] = true;
        }

        return array_keys($links);
    }

    /**
     * The regions of the card lists of a set page ("{{Set list tabs|EN,FR}}", else "{{Set navigation | lists = JP}}").
     *
     * @return list<string> upper case, in the page's order
     */
    public static function listRegions(string $wikitext): array
    {
        $tabs = YugipediaWikitext::templates($wikitext, 'Set list tabs')[0]['unnamed'][0] ?? null;
        $raw = $tabs ?? (YugipediaWikitext::templates($wikitext, 'Set navigation')[0]['named']['lists'] ?? '');

        $regions = [];
        foreach (explode(',', $raw) as $region) {
            $region = mb_strtoupper(trim($region));
            if (1 === preg_match('/\A[A-Z]{2,3}\z/', $region)) {
                $regions[$region] = true;
            }
        }

        return array_keys($regions);
    }

    /**
     * The entries of every "{{Set list}}" of a card list page, in order: code, name (HTML entities decoded), rarities
     * (as written, full names or abbreviations; the list's "rarities" when the entry gives none) and the description
     * option. A line without a code is skipped.
     *
     * @return list<array{code: string, name: string, rarities: list<string>, description: string|null}>
     */
    public static function setListEntries(string $wikitext): array
    {
        $entries = [];
        foreach (YugipediaWikitext::templates($wikitext, 'Set list') as $template) {
            $defaults = self::splitList($template['named']['rarities'] ?? '');
            foreach (self::lines($template['unnamed']) as [$values, $options]) {
                $code = $values[0] ?? '';
                $name = self::decode($values[1] ?? '');
                if (1 !== preg_match(self::CODE, $code) || '' === $name) {
                    continue;
                }
                $rarities = self::splitList($values[2] ?? '');
                $entries[] = [
                    'code' => mb_strtoupper($code),
                    'name' => $name,
                    'rarities' => [] === $rarities ? $defaults : $rarities,
                    'description' => $options['description'] ?? null,
                ];
            }
        }

        return $entries;
    }

    /**
     * The files of a gallery page: those its "{{Set gallery}}" entries name, as Yugipedia's module builds them
     * ("<CardImageName>-<SET>-<REGION>-<RARITY>[-<EDITION>][-<ALT>].<ext>", region and edition from the page title
     * "(TCG-EN-UE)"), else those of an old raw "<gallery>" whose caption gives the code ("[[TKN4-EN008]] ([[SR]])").
     * The rarity is as written (full name or abbreviation).
     *
     * @return list<array{code: string, rarity: string, file: string}>
     */
    public static function galleryFiles(string $title, string $wikitext): array
    {
        $templates = YugipediaWikitext::templates($wikitext, 'Set gallery');
        if ([] === $templates) {
            return self::rawGalleryFiles($wikitext);
        }

        $region = 1 === preg_match('/CG-([A-Za-z]+)/u', $title, $m) ? mb_strtoupper($m[1]) : 'EN';
        $titleEdition = 1 === preg_match('/CG-[A-Za-z]+-(\w+)/u', $title, $m) ? $m[1] : null;

        $files = [];
        foreach ($templates as $template) {
            $named = $template['named'];
            $globalRarity = '' !== ($named['rarity'] ?? '') ? $named['rarity'] : 'Common';
            $edition = '' !== ($named['edition'] ?? '') ? $named['edition'] : $titleEdition;
            $templateRegion = '' !== ($named['region'] ?? '') ? mb_strtoupper($named['region']) : $region;
            foreach (self::lines($template['unnamed']) as [$values, $options]) {
                $code = $values[0] ?? '';
                $name = self::decode($values[1] ?? '');
                if (1 !== preg_match(self::CODE, $code) || '' === $name) {
                    continue;
                }
                $rarity = '' !== ($values[2] ?? '') ? $values[2] : $globalRarity;
                $file = $options['file'] ?? null;
                if (null === $file) {
                    $alt = '' !== ($values[3] ?? '') ? $values[3] : ($named['alt'] ?? self::tokenAlt($name));
                    $parts = [
                        self::imageName($name),
                        $options['abbr'] ?? $named['abbr'] ?? str_replace('/', '', explode('-', $code, 2)[0]),
                        $templateRegion,
                        self::rarityAbbreviation($rarity),
                        $edition,
                        $alt,
                    ];
                    $file = implode('-', array_filter($parts, static fn (?string $part): bool => null !== $part && '' !== trim($part)))
                        .'.'.($options['extension'] ?? 'png');
                }
                $files[] = ['code' => mb_strtoupper($code), 'rarity' => $rarity, 'file' => $file];
            }
        }

        return $files;
    }

    /**
     * The name Yugipedia gives a card in its file names: the disambiguation "(card)" dropped, spaces and
     * punctuation removed ("Blue-Eyes White Dragon" is BlueEyesWhiteDragon, "Jinzo #7" Jinzo7).
     */
    public static function imageName(string $name): string
    {
        $name = trim(self::decode($name));
        // A token of a set is the card "Token" whatever its disambiguation ("Token (card)", "Token (Grinder)").
        $name = 1 === preg_match('/\AToken\s*\(.+\)\z/u', $name) ? 'Token' : (string) preg_replace('/\s*\((?:card)\)\z/iu', '', $name);

        return (string) preg_replace(self::IMAGE_NAME_DROPPED, '', $name);
    }

    /** The full name of a rarity written as Yugipedia abbreviates it ("UR" is Ultra Rare); a full name is kept. */
    public static function rarityName(string $rarity): string
    {
        $rarity = trim($rarity);

        return self::RARITIES[mb_strtolower($rarity)] ?? $rarity;
    }

    /** The abbreviation of a rarity in file names ("Ultra Rare" is UR; Ultimate Rare UtR). */
    public static function rarityAbbreviation(string $rarity): string
    {
        $wanted = mb_strtolower(trim($rarity));
        $abbreviation = null;
        foreach (self::RARITIES as $candidate => $full) {
            if (mb_strtolower($full) === $wanted) {
                $abbreviation = (string) $candidate;
                break;
            }
        }
        if (null === $abbreviation) {
            return trim($rarity);
        }

        // Yugipedia's own casing: UtR, ScR, PlScR...
        return match ($abbreviation) {
            'utr' => 'UtR',
            'scr' => 'ScR',
            'uscr' => 'UScR',
            'exscr' => 'ExScR',
            '20scr' => '20ScR',
            'qcscr' => 'QCScR',
            '10000scr' => '10000ScR',
            'pscr' => 'PScR',
            'plscr' => 'PlScR',
            'plr' => 'PlR',
            'gur' => 'GUR',
            'gscr' => 'GScR',
            'scpr' => 'ScPR',
            'str' => 'StR',
            'mlscr' => 'MLScR',
            'dscpr' => 'DScPR',
            default => mb_strtoupper($abbreviation),
        };
    }

    /**
     * The lines of the unnamed parameters of a list or gallery template: values split on ";", options after "//"
     * ("description::(Grinder Token)", "extension::jpg").
     *
     * @param list<string> $unnamed
     *
     * @return list<array{list<string>, array<string, string>}>
     */
    private static function lines(array $unnamed): array
    {
        $lines = [];
        foreach ($unnamed as $block) {
            foreach (preg_split('/\R/u', $block) ?: [] as $line) {
                if ('' === trim($line)) {
                    continue;
                }
                [$valuesText, $optionsText] = array_pad(explode('//', $line, 2), 2, '');
                // Entities first: "&amp;" holds the ";" that separates the values.
                $values = array_map('trim', explode(';', html_entity_decode($valuesText, \ENT_QUOTES | \ENT_HTML5, 'UTF-8')));
                $options = [];
                if (preg_match_all('/([A-Za-z][\w-]*)::(.*?)(?=\s*;\s*[A-Za-z][\w-]*::|\s*\z)/u', $optionsText, $matches, \PREG_SET_ORDER) > 0) {
                    foreach ($matches as $match) {
                        $options[mb_strtolower($match[1])] = trim($match[2]);
                    }
                }
                $lines[] = [$values, $options];
            }
        }

        return $lines;
    }

    /**
     * @return list<array{code: string, rarity: string, file: string}>
     */
    private static function rawGalleryFiles(string $wikitext): array
    {
        $files = [];
        if (preg_match_all('/<gallery[^>]*>(.*?)<\/gallery>/isu', self::withoutComments($wikitext), $galleries) < 1) {
            return [];
        }
        foreach ($galleries[1] as $gallery) {
            foreach (preg_split('/\R/u', $gallery) ?: [] as $line) {
                if (1 !== preg_match('/\A\s*([^|\n]+?\.(?:png|jpe?g|gif|webp))\s*\|(.*)\z/iu', $line, $m)) {
                    continue;
                }
                if (1 !== preg_match('/\[\[([A-Za-z0-9]+-[A-Za-z0-9]+)\]\]/u', $m[2], $code)) {
                    continue;
                }
                $rarity = 1 === preg_match('/\(\[\[(?:[^\]|]+\|)?([^\]|]+)\]\]\)/u', $m[2], $r) ? trim($r[1]) : 'Common';
                $files[] = ['code' => mb_strtoupper($code[1]), 'rarity' => $rarity, 'file' => trim($m[1])];
            }
        }

        return $files;
    }

    /** The alternative of a token named after it ("Token (Grinder)" is Grinder), as the gallery module reads it. */
    private static function tokenAlt(string $name): ?string
    {
        if (1 === preg_match('/\AToken\s*\((.+)\)\z/u', $name, $m) && 'card' !== mb_strtolower(trim($m[1]))) {
            return (string) preg_replace(self::IMAGE_NAME_DROPPED, '', $m[1]);
        }

        return null;
    }

    /** @return list<string> */
    private static function splitList(string $raw): array
    {
        return array_values(array_filter(array_map('trim', explode(',', $raw)), static fn (string $part): bool => '' !== $part));
    }

    private static function decode(string $text): string
    {
        return trim(html_entity_decode($text, \ENT_QUOTES | \ENT_HTML5, 'UTF-8'));
    }

    private static function withoutComments(string $wikitext): string
    {
        return (string) preg_replace('/<!--.*?(?:-->|\z)/su', '', $wikitext);
    }
}

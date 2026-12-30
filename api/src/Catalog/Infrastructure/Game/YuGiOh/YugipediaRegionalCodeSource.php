<?php

declare(strict_types=1);

namespace App\Catalog\Infrastructure\Game\YuGiOh;

use App\Catalog\Domain\Port\RegionalCodeSource;
use App\Catalog\Domain\Port\RegionalSetCodes;
use App\Catalog\Domain\RegionalCodes;
use App\Catalog\Domain\RegionalNumbering;

/**
 * Regional codes of the Yu-Gi-Oh! sets from Yugipedia. The set page is looked up by the set name, then by the set
 * code (Yugipedia redirects most codes to their set), and taken only when its infobox names the set's code as an
 * English prefix (prefix, na_, en_, eu_, oc_ or ae_prefix): a page of another set is never used.
 *
 * The regional prefixes (fr_, de_, it_, sp_, pt_ and eu_prefix: "LDD-F") give the codes without their language letter.
 * The early European printings (a single language letter: "LDD-F", "LOB-G") are numbered their own way: their card
 * list ("Set Card Lists:<set> (TCG-FR)") is matched card by card, by name, with the North American list (else the
 * English one), whose numbers are the catalogue's. Names are compared without case, spaces nor punctuation, so that
 * "Steel Ogre Grotto #1" (FR) is "Steel Ogre Grotto 1" (NA). A card whose name is missing from the English list, or
 * listed there more than once, is looked up in the European English list ("(TCG-EU)", "MRL-E104"): the early European
 * printings hold cards North America never had in the set, which the catalogue numbers as YGOPRODeck does ("104", or
 * "E103" when North America uses 103 for another card). A card found in neither is left unmapped and reported. The modern prefixes ("-FR") share the English numbering: nothing to map.
 */
final readonly class YugipediaRegionalCodeSource implements RegionalCodeSource
{
    /** Infobox key => region (Yugipedia's "sp" is Spanish). */
    private const REGIONS = ['fr' => 'fr', 'de' => 'de', 'it' => 'it', 'sp' => 'es', 'pt' => 'pt', 'eu' => 'eu'];
    /** Infobox key => suffix of its card list page. */
    private const LISTS = ['fr' => 'FR', 'de' => 'DE', 'it' => 'IT', 'sp' => 'SP', 'pt' => 'PT', 'eu' => 'EU'];
    /** Infobox fields holding the English code of the set ("prefix" alone: a modern set, one code everywhere). */
    private const ENGLISH_PREFIXES = ['prefix', 'na_prefix', 'en_prefix', 'eu_prefix', 'oc_prefix', 'ae_prefix'];
    /** The English card lists, the first printing (numbers of the catalogue) first. */
    private const ENGLISH_LISTS = ['NA', 'EN'];
    /** A prefix: the code, then an optional language ("LDD-F", "PHNI-FR", "SDY"). */
    private const PREFIX = '/\A([A-Z0-9]{1,12})(?:-([A-Z]{1,2}))?\z/';

    public function __construct(
        private YugipediaPages $pages,
        private YuGiOhRules $rules,
    ) {
    }

    public function find(array $sets): array
    {
        if ([] === $sets) {
            return [];
        }

        $infoboxes = $this->setPages($sets);

        /** @var array<string, array<string, string>> $wanted set code => (regional prefix => list title) */
        $wanted = [];
        /** @var array<string, RegionalCodes> $codes */
        $codes = [];
        foreach ($infoboxes as $code => [$title, $fields]) {
            $regional = [];
            foreach (self::REGIONS as $key => $region) {
                $prefix = self::prefix($fields[$key.'_prefix'] ?? '');
                if (null === $prefix) {
                    continue;
                }
                $regional[$region] = $prefix[0];
                if (1 === \strlen($prefix[1])) {
                    $wanted[$code][$prefix[0].'-'.$prefix[1]] = self::listTitle($title, self::LISTS[$key]);
                }
            }
            $codes[$code] = RegionalCodes::fromArray($regional);
        }

        $lists = $this->cardLists($infoboxes, $wanted);

        $found = [];
        foreach ($codes as $code => $regional) {
            $numbering = [];
            $unmatched = [];
            $english = null;
            foreach (self::ENGLISH_LISTS as $suffix) {
                $english ??= $lists[self::listTitle($infoboxes[$code][0], $suffix)] ?? null;
            }
            if (null !== $english) {
                $numbers = $this->englishNumbers($english);
                $european = $this->europeanNumbers($lists[self::listTitle($infoboxes[$code][0], 'EU')] ?? [], $numbers);
                foreach ($wanted[$code] ?? [] as $prefix => $listTitle) {
                    if (isset($lists[$listTitle])) {
                        [$numbering[$prefix], $left] = self::mapped($lists[$listTitle], $prefix, $numbers, $european);
                        if ([] !== $left) {
                            $unmatched[$prefix] = $left;
                        }
                    }
                }
            }
            $found[(string) $code] = new RegionalSetCodes($regional, RegionalNumbering::fromArray($numbering), $unmatched);
        }

        return $found;
    }

    /**
     * The infobox of each set found: by name first, then by code for the others.
     *
     * @param array<string, string> $sets name by set code
     *
     * @return array<string, array{string, array<string, string>}> by set code: page title and infobox fields
     */
    private function setPages(array $sets): array
    {
        $found = [];
        $byName = $this->pages->fetch(array_values(array_unique($sets)));
        $retry = [];
        foreach ($sets as $code => $name) {
            $code = (string) $code;
            $page = $byName[$name] ?? null;
            $fields = null === $page ? [] : YugipediaWikitext::infobox($page->wikitext);
            if (null !== $page && self::isPageOf($fields, $code)) {
                $found[$code] = [$page->title, $fields];
            } else {
                $retry[] = $code;
            }
        }

        if ([] !== $retry) {
            $byCode = $this->pages->fetch($retry);
            foreach ($retry as $code) {
                $page = $byCode[$code] ?? null;
                $fields = null === $page ? [] : YugipediaWikitext::infobox($page->wikitext);
                if (null !== $page && self::isPageOf($fields, $code)) {
                    $found[$code] = [$page->title, $fields];
                }
            }
        }

        $ordered = [];
        foreach (array_keys($sets) as $code) {
            if (isset($found[(string) $code])) {
                $ordered[(string) $code] = $found[(string) $code];
            }
        }

        return $ordered;
    }

    /**
     * The card lists needed, in as few requests as possible: the regional ones wanted and the English ones.
     *
     * @param array<string, array{string, array<string, string>}> $infoboxes
     * @param array<string, array<string, string>>                $wanted
     *
     * @return array<string, list<array{code: string, name: string}>> by list title, only those found
     */
    private function cardLists(array $infoboxes, array $wanted): array
    {
        $titles = [];
        foreach ($wanted as $code => $lists) {
            array_push($titles, ...array_values($lists));
            foreach (self::ENGLISH_LISTS as $suffix) {
                $titles[] = self::listTitle($infoboxes[$code][0], $suffix);
            }
        }
        if ([] === $titles) {
            return [];
        }

        $lists = [];
        foreach ($this->pages->fetch(array_values(array_unique($titles))) as $title => $page) {
            $lists[$title] = YugipediaWikitext::setList($page->wikitext);
        }

        return $lists;
    }

    /**
     * @param list<array{code: string, name: string}> $entries
     *
     * @return array<string, list<string>> normalised card name => its numbers in the catalogue's numbering
     */
    private function englishNumbers(array $entries): array
    {
        $numbers = [];
        foreach ($entries as $entry) {
            $numbers[self::nameKey($entry['name'])][] = $this->rules->numberFromSourceCode($entry['code']);
        }

        return array_map(static fn (array $list): array => array_values(array_unique($list)), $numbers);
    }

    /**
     * The catalogue numbers of the cards of the European English list missing from the English one: the plain number,
     * or with its region letter when the English list uses that number ("E103"). Only single-letter European codes.
     *
     * @param list<array{code: string, name: string}> $entries the European English list
     * @param array<string, list<string>>             $numbers English numbers by normalised name
     *
     * @return array<string, list<string>> normalised card name => its numbers in the catalogue's numbering
     */
    private function europeanNumbers(array $entries, array $numbers): array
    {
        $used = array_fill_keys(array_merge(...array_values($numbers)), true);
        $european = [];
        foreach ($entries as $entry) {
            $key = self::nameKey($entry['name']);
            $rest = substr($entry['code'], (int) strpos($entry['code'], '-') + 1);
            $number = $this->rules->numberFromSourceCode($entry['code']);
            $region = str_ends_with($rest, $number) ? substr($rest, 0, \strlen($rest) - \strlen($number)) : '';
            if (isset($numbers[$key]) || !str_contains($entry['code'], '-') || 1 !== \strlen($region)) {
                continue;
            }
            $european[$key][] = isset($used[$number]) ? $region.$number : $number;
        }

        return array_map(static fn (array $list): array => array_values(array_unique($list)), $european);
    }

    /**
     * @param list<array{code: string, name: string}> $entries  the regional list
     * @param array<string, list<string>>             $numbers  English numbers by normalised name
     * @param array<string, list<string>>             $european European English numbers by normalised name, for the others
     *
     * @return array{array<string, string>, list<string>} regional number => English number, for the cards with exactly
     *                                                    one English number; then the printed code and name of the others
     */
    private static function mapped(array $entries, string $prefix, array $numbers, array $european = []): array
    {
        $map = [];
        $left = [];
        foreach ($entries as $entry) {
            if (!str_starts_with($entry['code'], $prefix)) {
                continue;
            }
            $regional = substr($entry['code'], \strlen($prefix));
            $key = self::nameKey($entry['name']);
            $english = $numbers[$key] ?? $european[$key] ?? [];
            if ('' === $regional) {
                continue;
            }
            if (1 === \count($english)) {
                $map[$regional] = $english[0];
            } else {
                $left[] = $entry['code'].' '.$entry['name'];
            }
        }

        return [$map, $left];
    }

    /** @param array<string, string> $fields */
    private static function isPageOf(array $fields, string $code): bool
    {
        foreach (self::ENGLISH_PREFIXES as $field) {
            $prefix = self::prefix($fields[$field] ?? '');
            if (null !== $prefix && $prefix[0] === mb_strtoupper($code)) {
                return true;
            }
        }

        return false;
    }

    /** @return array{string, string}|null the code and the language letters (possibly empty); null when not a prefix */
    private static function prefix(string $value): ?array
    {
        if (1 !== preg_match(self::PREFIX, trim($value), $m)) {
            return null;
        }

        return [$m[1], $m[2] ?? ''];
    }

    private static function listTitle(string $setTitle, string $suffix): string
    {
        return \sprintf('Set Card Lists:%s (TCG-%s)', $setTitle, $suffix);
    }

    private static function nameKey(string $name): string
    {
        return (string) preg_replace('/[^\p{L}\p{N}]+/u', '', mb_strtolower(html_entity_decode($name, \ENT_QUOTES | \ENT_HTML5, 'UTF-8')));
    }
}

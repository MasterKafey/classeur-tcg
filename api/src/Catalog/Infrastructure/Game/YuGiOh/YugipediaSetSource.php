<?php

declare(strict_types=1);

namespace App\Catalog\Infrastructure\Game\YuGiOh;

use App\Catalog\Application\Exception\ImageUnavailable;
use App\Catalog\Application\OnDemandSetRules;
use App\Catalog\Domain\Exception\CatalogSourceUnavailable;
use App\Catalog\Domain\Finish;
use App\Catalog\Domain\Port\OnDemandSet;
use App\Catalog\Domain\Port\OnDemandSetSource;
use App\Catalog\Domain\Port\SourceCard;
use App\Catalog\Domain\Port\SourcePrinting;
use App\Catalog\Domain\SetOrigin;

/**
 * The Yu-Gi-Oh! sets YGOPRODeck does not list (Japanese decks such as SK2, token packs such as TKN3), added on demand
 * from Yugipedia (MediaWiki API, through YugipediaPages: one request per second, pages kept a day).
 *
 * A set is its card list page, the reference: "Set Card Lists:<set page> (<TCG|OCG>-<region>)". Looking up a code or a
 * page name follows the redirects (SK2 leads to its set page) and reads "<query> (disambiguation)" too (TKN3 names
 * three sets); each set page found gives its preferred card list (English first, then Japanese): at most three
 * requests. Cards are the entries of that list whose code is the set's printed code, numbered without it (SK2-001 is
 * 001, TKN3-EN001 is 001), named in English (French from the card page), with the card page as source id ("Token
 * (card)|001" when the page stands for several numbers, as tokens do). Images are the files of the set's galleries,
 * whose names Yugipedia derives from the entries: their URL on img.yugipedia.com follows from the name.
 */
final readonly class YugipediaSetSource implements OnDemandSetSource
{
    private const LIST_PREFIX = 'Set Card Lists:';
    private const GALLERY_PREFIX = 'Set Card Galleries:';
    private const REFERENCE = '/\ASet Card Lists:(.+) \((TCG|OCG)-([A-Z]{2,3})\)\z/u';
    private const IMAGE_HOST = 'https://img.yugipedia.com/';
    private const ILLEGAL_TITLE = '/[|#<>\[\]{}\x00-\x1f]/u';
    /** Sets read from one disambiguation page, at most (TKN4 lists 22). */
    private const MAX_CANDIDATES = 40;
    /** The regions of the Official Card Game (Asia); any other is the Trading Card Game. */
    private const OCG_REGIONS = ['JP', 'JA', 'AE', 'KR', 'TC', 'SC'];
    /** Which card list of a set is offered: English first, then the Japanese and Asian ones, else the first listed. */
    private const PREFERRED_REGIONS = ['EN', 'NA', 'EU', 'OC', 'AU', 'JP', 'AE', 'KR'];
    /** Galleries, best first: 1st Edition, Unlimited, Limited, then none (OCG). */
    private const EDITIONS = ['1E', 'UE', 'LE', null];
    private const MAX_PAGE_ID_LENGTH = 64;

    public function __construct(
        private YugipediaPageReader $pages,
        private YuGiOhRules $rules,
        /** Every image URL becomes this one (CATALOG_SOURCE=fixture: the placeholder); null for the real files. */
        private ?string $placeholderImageUrl = null,
    ) {
    }

    public function origin(): SetOrigin
    {
        return SetOrigin::Yugipedia;
    }

    public function lookUp(string $query): array
    {
        $title = self::title($query);
        if (null === $title) {
            return [];
        }
        if (str_starts_with($title, self::LIST_PREFIX)) {
            $found = $this->find($title);

            return null === $found ? [] : [$found];
        }

        // A short word is a code (SK2) or a page name ("Kuriboh"): both, in the same request.
        $asked = [];
        foreach (array_unique([self::codeOrTitle($title), $title]) as $name) {
            array_push($asked, $name, $name.' (disambiguation)');
        }
        $fetched = $this->pages->fetch($asked);

        /** @var array<string, YugipediaPage> $setPages by final title */
        $setPages = [];
        $listed = [];
        foreach ($asked as $name) {
            $page = $fetched[$name] ?? null;
            if (null === $page) {
                continue;
            }
            if (YugipediaSetWikitext::isSetPage($page->wikitext)) {
                $setPages[$page->title] = $page;
            } elseif (YugipediaSetWikitext::isDisambiguation($page->wikitext)) {
                array_push($listed, ...YugipediaSetWikitext::disambiguationLinks($page->wikitext));
            }
        }
        $listed = \array_slice(array_values(array_unique(array_diff($listed, array_keys($setPages)))), 0, self::MAX_CANDIDATES);
        foreach ($this->pages->fetch($listed) as $page) {
            if (YugipediaSetWikitext::isSetPage($page->wikitext)) {
                $setPages[$page->title] ??= $page;
            }
        }

        return $this->candidates(array_values($setPages));
    }

    public function find(string $reference): ?OnDemandSet
    {
        if (1 !== preg_match(self::REFERENCE, $reference, $m) || 1 === preg_match(self::ILLEGAL_TITLE, $reference)) {
            return null;
        }
        $fetched = $this->pages->fetch([$m[1], $reference]);
        $setPage = $fetched[$m[1]] ?? null;
        $list = $fetched[$reference] ?? null;
        if (null === $setPage || null === $list || !YugipediaSetWikitext::isSetPage($setPage->wikitext)) {
            return null;
        }

        return $this->candidate($setPage, $m[3], $reference, $list->wikitext);
    }

    public function fetchSet(string $reference, string $printedCode): array
    {
        if (1 !== preg_match(self::REFERENCE, $reference) || 1 === preg_match(self::ILLEGAL_TITLE, $reference)) {
            return [];
        }
        $list = $this->pages->fetch([$reference])[$reference] ?? null;
        if (null === $list) {
            return [];
        }

        $entries = self::ownEntries(YugipediaSetWikitext::setListEntries($list->wikitext), $printedCode);
        if (\count($entries) > OnDemandSetRules::MAX_CARDS) {
            // Checked when the set was added; a list grown past it since is no set (the set fails, its cards stay).
            throw new CatalogSourceUnavailable(\sprintf('Yugipedia card list of more than %d cards', OnDemandSetRules::MAX_CARDS));
        }
        $pages = array_values(array_unique(array_map(static fn (array $entry): string => self::pageTitle($entry['name']), $entries)));
        $cardPages = $this->pages->fetch($pages);

        // The source card id: the card page; with its description when the list gives one (the tokens of a pack:
        // "Token (card)|Grinder Token"), so that a token inserted before them leaves the others their id; with the
        // number only when nothing else tells apart the entries of a page.
        $keys = [];
        foreach ($entries as $i => $entry) {
            $page = self::pageTitle($entry['name']);
            $detail = self::detail($entry['description']);
            $keys[$i] = '' !== $detail ? $page.'|'.$detail : $page;
        }
        $keyCounts = array_count_values($keys);

        $cards = [];
        foreach ($entries as $i => $entry) {
            $page = self::pageTitle($entry['name']);
            $number = $this->rules->numberFromSourceCode($entry['code']);
            $card = YugipediaWikitext::infobox(isset($cardPages[$page]) ? $cardPages[$page]->wikitext : '', 'CardTable2');

            $cards[] = new SourceCard(
                self::sourceCardId($keys[$i], $number, $keyCounts[$keys[$i]] > 1),
                $number,
                self::names($entry['name'], $entry['description'], $card['fr_name'] ?? null),
                $this->rules->attributesFrom(self::sourceTypes($card)),
                $this->printings($entry['rarities']),
            );
        }

        return $cards;
    }

    public function imageUrls(string $reference, string $number): array
    {
        if (1 !== preg_match(self::REFERENCE, $reference, $m) || 1 === preg_match(self::ILLEGAL_TITLE, $reference)) {
            return [];
        }
        $titles = [];
        foreach (self::EDITIONS as $edition) {
            $titles[] = self::GALLERY_PREFIX.$m[1].' ('.$m[2].'-'.$m[3].(null === $edition ? '' : '-'.$edition).')';
        }
        try {
            $galleries = $this->pages->fetch($titles);
        } catch (CatalogSourceUnavailable $e) {
            throw new ImageUnavailable($e->getMessage(), previous: $e);
        }

        $urls = [];
        foreach ($titles as $title) {
            $gallery = $galleries[$title] ?? null;
            if (null === $gallery) {
                continue;
            }
            foreach (YugipediaSetWikitext::galleryFiles($title, $gallery->wikitext) as $file) {
                if ($this->rules->numberFromSourceCode($file['code']) !== $number) {
                    continue;
                }
                $rarity = $this->rules->rarityCodeFor(YugipediaSetWikitext::rarityName($file['rarity']));
                if (null !== $rarity) {
                    $urls[$rarity->toString()] ??= $this->fileUrl($file['file']);
                }
            }
        }

        return $urls;
    }

    /**
     * @param list<YugipediaPage> $setPages
     *
     * @return list<OnDemandSet>
     */
    private function candidates(array $setPages): array
    {
        $chosen = [];
        foreach ($setPages as $page) {
            $region = self::preferredRegion(YugipediaSetWikitext::listRegions($page->wikitext));
            $chosen[] = [$page, $region, self::reference($page->title, $region)];
        }
        $lists = $this->pages->fetch(array_map(static fn (array $entry): string => $entry[2], $chosen));

        $candidates = [];
        foreach ($chosen as [$page, $region, $reference]) {
            $list = $lists[$reference] ?? null;
            if (null !== $list) {
                $candidates[] = $this->candidate($page, $region, $reference, $list->wikitext);
            }
        }

        return $candidates;
    }

    private function candidate(YugipediaPage $page, string $region, string $reference, string $listWikitext): OnDemandSet
    {
        $infobox = YugipediaWikitext::infobox($page->wikitext, 'Infobox set');
        $entries = YugipediaSetWikitext::setListEntries($listWikitext);
        $code = null === ($entries[0] ?? null) ? self::prefixOf($infobox) : explode('-', $entries[0]['code'], 2)[0];

        $numbers = [];
        foreach (self::ownEntries($entries, $code) as $entry) {
            $numbers[$this->rules->numberFromSourceCode($entry['code'])] = true;
        }
        $name = self::plain($infobox['en_name'] ?? '');

        return new OnDemandSet(
            $reference,
            $page->title,
            '' !== $name ? $name : $page->title,
            $code,
            $region,
            \count($numbers),
            self::releaseDate($infobox, $region),
        );
    }

    /**
     * The entries of the list printed with the set's code (a list may hold cards of other sets).
     *
     * @param list<array{code: string, name: string, rarities: list<string>, description: string|null}> $entries
     *
     * @return list<array{code: string, name: string, rarities: list<string>, description: string|null}>
     */
    private static function ownEntries(array $entries, string $code): array
    {
        $prefix = mb_strtoupper(trim($code)).'-';

        return array_values(array_filter($entries, static fn (array $entry): bool => str_starts_with($entry['code'], $prefix)));
    }

    /**
     * @param list<string> $rarities as written on the list
     *
     * @return list<SourcePrinting>
     */
    private function printings(array $rarities): array
    {
        $printings = [];
        foreach ($rarities as $written) {
            $label = YugipediaSetWikitext::rarityName($written);
            $code = $this->rules->rarityCodeFor($label);
            if (null !== $code) {
                $printings[] = new SourcePrinting($code, Finish::Normal, $label);
            }
        }

        return $printings;
    }

    /**
     * English and French names: the name of the list ("(card)" dropped); a token takes its description
     * ("Token (Grinder Token)", "Jeton (Grinder Token)").
     *
     * @return array<string, string>
     */
    private static function names(string $listed, ?string $description, ?string $french): array
    {
        $english = trim((string) preg_replace('/\s*\(card\)\z/iu', '', $listed));
        $french = null === $french ? '' : self::plain($french);
        $detail = self::detail($description);
        if ('' !== $detail && 'Token' === $english) {
            $english .= ' ('.$detail.')';
            $french = '' === $french ? '' : $french.' ('.$detail.')';
        }

        $names = ['en' => '' !== $english ? $english : $listed];
        if ('' !== $french) {
            $names['fr'] = $french;
        }

        return $names;
    }

    /**
     * What YuGiOhRules::attributesFrom() reads, as YGOPRODeck writes it: "Spell Card" with its property, "Effect
     * Monster" (the types after the race), "Token".
     *
     * @param array<string, string> $card fields of the card page's CardTable2
     *
     * @return array{type: string, race: string}
     */
    private static function sourceTypes(array $card): array
    {
        $kind = mb_strtolower(self::plain($card['card_type'] ?? ''));
        $property = self::plain($card['property'] ?? '');

        return match ($kind) {
            'spell' => ['type' => 'Spell Card', 'race' => $property],
            'trap' => ['type' => 'Trap Card', 'race' => $property],
            'token' => ['type' => 'Token', 'race' => ''],
            default => (static function (string $types): array {
                $parts = array_values(array_filter(array_map('trim', explode('/', $types)), static fn (string $part): bool => '' !== $part));
                $race = array_shift($parts) ?? '';

                return ['type' => trim(implode(' ', $parts).' Monster'), 'race' => $race];
            })(self::plain($card['types'] ?? '')),
        };
    }

    /** The description of a list entry, plainly: no markup, no enclosing parentheses, no quotes ("Grinder Token"). */
    private static function detail(?string $description): string
    {
        $detail = null === $description ? '' : self::plain(trim($description));
        $detail = trim((string) preg_replace('/\A\((.*)\)\z/su', '$1', $detail));

        return trim((string) preg_replace('/\s+/u', ' ', str_replace('"', '', $detail)));
    }

    /** The source card id: its key (page, description), with the number when the key stands for several numbers; hashed when too long. */
    private static function sourceCardId(string $key, string $number, bool $shared): string
    {
        $id = $shared ? $key.'|'.$number : $key;

        return mb_strlen($id) <= self::MAX_PAGE_ID_LENGTH ? $id : 'yugipedia:'.hash('xxh128', $id);
    }

    /** The page of a card as a list names it: "#" cannot be in a title ("Luster Dragon #2" is Luster Dragon 2). */
    private static function pageTitle(string $listed): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', str_replace('#', '', $listed)));
    }

    /** @param list<string> $regions */
    private static function preferredRegion(array $regions): string
    {
        foreach (self::PREFERRED_REGIONS as $preferred) {
            if (\in_array($preferred, $regions, true)) {
                return $preferred;
            }
        }

        return $regions[0] ?? 'EN';
    }

    private static function reference(string $page, string $region): string
    {
        $game = \in_array($region, self::OCG_REGIONS, true) ? 'OCG' : 'TCG';

        return self::LIST_PREFIX.$page.' ('.$game.'-'.$region.')';
    }

    /** @param array<string, string> $infobox */
    private static function prefixOf(array $infobox): string
    {
        foreach (['prefix', 'en_prefix', 'na_prefix', 'jp_prefix'] as $field) {
            $prefix = self::plain($infobox[$field] ?? '');
            if ('' !== $prefix) {
                return explode('-', $prefix, 2)[0];
            }
        }

        return '';
    }

    /**
     * The release date of the region's cards ("December 11, 2003"), else the English one, else the first given.
     *
     * @param array<string, string> $infobox
     */
    private static function releaseDate(array $infobox, string $region): ?\DateTimeImmutable
    {
        $fields = [mb_strtolower($region).'_release_date', 'en_release_date', 'na_release_date', 'eu_release_date', 'jp_release_date'];
        foreach ($infobox as $field => $value) {
            if (str_ends_with($field, '_release_date')) {
                $fields[] = $field;
            }
        }
        foreach (array_unique($fields) as $field) {
            $text = self::plain(explode('<ref', $infobox[$field] ?? '', 2)[0]);
            foreach (['!F j, Y', '!Y-m-d', '!F Y'] as $format) {
                $date = '' === $text ? false : \DateTimeImmutable::createFromFormat($format, $text, new \DateTimeZone('UTC'));
                if (false !== $date && false === \DateTimeImmutable::getLastErrors()) {
                    return $date;
                }
            }
        }

        return null;
    }

    private function fileUrl(string $file): string
    {
        if (null !== $this->placeholderImageUrl) {
            return $this->placeholderImageUrl;
        }
        $name = str_replace(' ', '_', $file);
        $hash = md5($name);

        return self::IMAGE_HOST.$hash[0].'/'.substr($hash, 0, 2).'/'.rawurlencode($name);
    }

    /**
     * What a user typed, as a page title: a link of the wiki reduced to its page, underscores as spaces. Null when
     * it cannot be a title.
     */
    private static function title(string $query): ?string
    {
        $title = trim($query);
        if (1 === preg_match('~\Ahttps?://(?:www\.)?yugipedia\.com/wiki/([^?#]+)~iu', $title, $m)) {
            $title = rawurldecode($m[1]);
        }
        $title = trim((string) preg_replace('/\s+/u', ' ', str_replace('_', ' ', $title)));

        return '' === $title || 1 === preg_match(self::ILLEGAL_TITLE, $title) ? null : $title;
    }

    /** A title that may be a set code (2 to 8 letters and digits), in upper case; any other one as is. */
    private static function codeOrTitle(string $title): string
    {
        return 1 === preg_match('/\A[A-Za-z0-9]{2,8}\z/', $title) ? mb_strtoupper($title) : $title;
    }

    /** Text without its wiki markup: links read as their label, templates and HTML tags dropped. */
    private static function plain(string $text): string
    {
        $text = (string) preg_replace('/\[\[(?:[^\]|]*\|)?([^\]]*)\]\]/u', '$1', $text);
        $text = (string) preg_replace('/\{\{[^{}]*\}\}/u', '', $text);
        $text = (string) preg_replace("/'{2,}/u", '', $text);
        $text = strip_tags($text);

        return trim(html_entity_decode($text, \ENT_QUOTES | \ENT_HTML5, 'UTF-8'));
    }
}

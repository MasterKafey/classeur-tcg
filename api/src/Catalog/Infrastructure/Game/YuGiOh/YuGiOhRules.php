<?php

declare(strict_types=1);

namespace App\Catalog\Infrastructure\Game\YuGiOh;

use App\Catalog\Domain\Exception\InvalidMarketLanguage;
use App\Catalog\Domain\GameCode;
use App\Catalog\Domain\MarketLinkInput;
use App\Catalog\Domain\MarketLinks;
use App\Catalog\Domain\Port\GameRules;
use App\Catalog\Domain\QuickEntry\QuickEntryParse;
use App\Catalog\Domain\QuickEntry\QuickEntrySet;
use App\Catalog\Domain\Rarity;
use App\Catalog\Domain\RarityCode;

final class YuGiOhRules implements GameRules
{
    public const GAME = 'yugioh';

    private const NUMBER_PATTERN = '/\A(?:EN|FR|DE|IT|PT|SP|JP|KR|E|F|G|I|P|S)?([A-Z]?\d.*)\z/';
    private const UNKNOWN_ORDER = 900;

    /** Language => the two letters that precede the number of a card in that language. */
    private const LANGUAGE_PREFIXES = ['fr' => 'FR', 'en' => 'EN', 'de' => 'DE', 'it' => 'IT', 'es' => 'SP', 'pt' => 'PT'];
    private const MONSTER_TAGS = ['link', 'xyz', 'synchro', 'fusion', 'ritual', 'pendulum', 'toon', 'tuner'];

    /** Source set_rarity (lowercase) => code. */
    private const SOURCE_RARITIES = [
        'common' => 'C',
        'short print' => 'C',
        'super short print' => 'C',
        'rare' => 'R',
        'super rare' => 'SR',
        'ultra rare' => 'UR',
        // YGOPRODeck lists Extended Arts as "New" today (see YgoProDeckSource); these labels are ready for a relabel.
        'extended art' => 'EA',
        'extended art rare' => 'EA',
        'ultra rare (extended art)' => 'EA',
        'ultra rare extended art' => 'EA',
        'ultimate rare' => 'UTR',
        'secret rare' => 'SCR',
        'ghost rare' => 'GR',
        'prismatic secret rare' => 'PRSR',
        'platinum secret rare' => 'PSCR',
        'quarter century secret rare' => 'QCSR',
        "collector's rare" => 'CR',
        'starlight rare' => 'STR',
        'grand master rare' => 'GMR',
    ];

    /** code, label, short label, order, prestige, quick-entry aliases, eBay keyword, quick-entry hint */
    private const RARITIES = [
        ['C', 'Commune', 'Commune', 10, false, '^c$|^com', 'common', 'c'],
        ['R', 'Rare', 'Rare', 20, false, '^r$|^rare$', 'rare', 'r'],
        ['SR', 'Super Rare', 'Super', 30, false, '^super', 'super rare', 'super'],
        ['UR', 'Ultra Rare', 'UR', 40, false, '^u\.?r$|^ultra(rare)?$', 'ultra rare', 'ur'],
        ['EA', 'UR extended art', 'Extended', 45, false, 'ext', 'extended art', 'extend art'],
        ['UTR', 'Ultimate Rare', 'Ultimate', 50, false, '^utr$|ultim', 'ultimate rare', 'ultimate'],
        ['SCR', 'Rare Secrète', 'Secrète', 60, false, '^scr$|secr|^sr$', 'secret rare', 'sr'],
        ['GR', 'Ghost Rare', 'Ghost', 70, true, 'ghost|^gr$', 'ghost rare', 'ghost'],
        ['PRSR', 'Prismatic Secret Rare', 'Prismatique', 72, true, 'prism', 'prismatic secret rare', 'prism'],
        ['PSCR', 'Platinum Secret Rare', 'Platine', 74, true, 'plat', 'platinum secret rare', 'platine'],
        ['QCSR', 'Quarter Century Secret Rare', '25e anniv.', 76, true, 'quarter|^qc|25', 'quarter century', 'quarter'],
        ['CR', "Collector's Rare", 'Collector', 78, true, 'collec|^cr$', "collector's rare", 'collector'],
        ['STR', 'Starlight', 'Starlight', 80, true, 'star', 'starlight', 'starlight'],
        ['GMR', 'Grand Master', 'GMR', 90, true, 'gmr|grand', 'grand master', 'gmr'],
    ];

    public function numberFromSourceCode(string $code): string
    {
        $dash = strpos($code, '-');
        $rest = false === $dash ? $code : substr($code, $dash + 1);

        return 1 === preg_match(self::NUMBER_PATTERN, $rest, $m) ? $m[1] : $rest;
    }

    public function normalizeName(string $name): string
    {
        return trim(html_entity_decode($name, \ENT_QUOTES | \ENT_HTML5, 'UTF-8'));
    }

    public function rarityCodeFor(string $sourceRarity): ?RarityCode
    {
        $name = $this->normalizeName($sourceRarity);
        if ('' === $name || 'new' === strtolower($name) || ctype_digit($name)) {
            return null;
        }

        $known = self::SOURCE_RARITIES[strtolower($name)] ?? null;
        if (null !== $known) {
            return RarityCode::fromString($known);
        }

        return RarityCode::generatedFrom($name);
    }

    public function rarities(): array
    {
        $game = GameCode::fromString(self::GAME);

        return array_map(
            static fn (array $r): Rarity => new Rarity($game, RarityCode::fromString($r[0]), $r[1], $r[2], $r[3], $r[4], $r[5], $r[6], $r[7]),
            self::RARITIES,
        );
    }

    public function applySetRules(string $setCode, array $raritiesByNumber): array
    {
        $result = [];
        foreach ($raritiesByNumber as $number => $codes) {
            $strings = array_map(static fn (RarityCode $c): string => $c->toString(), $codes);

            if ('MAMO' === $setCode && 1 === preg_match('/\A0(?:0[1-9]|1\d|20)\z/', (string) $number)) {
                $strings[] = 'EA';
                if (\in_array((string) $number, ['019', '020'], true)) {
                    $strings = array_filter($strings, static fn (string $c): bool => 'UR' !== $c);
                }
            }

            $strings = array_values(array_unique($strings));
            usort($strings, fn (string $a, string $b): int => $this->orderOf($a) <=> $this->orderOf($b));
            $result[$number] = array_map(RarityCode::fromString(...), $strings);
        }

        return $result;
    }

    public function attributesFrom(array $sourceCard): array
    {
        $type = \is_string($sourceCard['type'] ?? null) ? $sourceCard['type'] : '';
        $race = \is_string($sourceCard['race'] ?? null) ? strtolower($sourceCard['race']) : '';

        if (str_contains($type, 'Spell')) {
            return ['family' => 'spell', 'tags' => '' === $race ? [] : [$race]];
        }
        if (str_contains($type, 'Trap')) {
            return ['family' => 'trap', 'tags' => '' === $race ? [] : [$race]];
        }

        $tags = [];
        foreach (self::MONSTER_TAGS as $tag) {
            if (1 === preg_match('/\b'.$tag.'\b/i', $type)) {
                $tags[] = $tag;
            }
        }
        // "Normal Monster", "Normal Tuner Monster", "Pendulum Normal Monster"...: a whole word, never with Effect.
        $tags[] = 1 === preg_match('/\bNormal\b/', $type) && 1 !== preg_match('/\bEffect\b/', $type) ? 'normal' : 'effect';

        return ['family' => 'monster', 'tags' => $tags];
    }

    public function defaultRarity(): RarityCode
    {
        return RarityCode::fromString('C');
    }

    public function quickEntrySeparators(): string
    {
        return YuGiOhQuickEntryParser::SEPARATORS;
    }

    public function parseQuickEntry(string $text, QuickEntrySet $set): QuickEntryParse
    {
        return (new YuGiOhQuickEntryParser())->parse($text, $set);
    }

    public function marketLinks(MarketLinkInput $input): MarketLinks
    {
        $prefix = self::LANGUAGE_PREFIXES[$input->language] ?? throw new InvalidMarketLanguage();
        $query = trim($input->setCode.'-'.$prefix.$input->number.' '.$input->rarity->ebayKeyword);

        return new MarketLinks(
            'https://www.cardmarket.com/fr/YuGiOh/Products/Search?searchString='.rawurlencode($input->englishName),
            'https://www.ebay.fr/sch/i.html?LH_Sold=1&LH_Complete=1&_nkw='.rawurlencode($query),
        );
    }

    private function orderOf(string $code): int
    {
        foreach (self::RARITIES as $r) {
            if ($r[0] === $code) {
                return $r[3];
            }
        }

        return self::UNKNOWN_ORDER;
    }
}

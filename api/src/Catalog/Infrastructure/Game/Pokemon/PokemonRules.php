<?php

declare(strict_types=1);

namespace App\Catalog\Infrastructure\Game\Pokemon;

use App\Catalog\Domain\Exception\InvalidMarketLanguage;
use App\Catalog\Domain\GameCode;
use App\Catalog\Domain\MarketLinkInput;
use App\Catalog\Domain\MarketLinks;
use App\Catalog\Domain\Port\GameRules;
use App\Catalog\Domain\QuickEntry\QuickEntryParse;
use App\Catalog\Domain\QuickEntry\QuickEntrySet;
use App\Catalog\Domain\Rarity;
use App\Catalog\Domain\RarityCode;

final class PokemonRules implements GameRules
{
    public const GAME = 'pokemon';

    private const UNKNOWN_ORDER = 900;
    private const ATTRIBUTES = ['category', 'hp', 'types', 'stage', 'illustrator', 'regulationMark'];

    /** Source rarity (French or English, lowercase) => code. */
    private const SOURCE_RARITIES = [
        'commune' => 'C', 'common' => 'C',
        'peu commune' => 'U', 'uncommon' => 'U',
        'rare' => 'R',
        'holo rare' => 'RH', 'rare holo' => 'RH',
        'ace spec rare' => 'ACE', 'ace spec' => 'ACE',
        'double rare' => 'RR',
        'ultra rare' => 'UR',
        'illustration rare' => 'IR',
        'shiny rare' => 'SSR',
        'illustration spéciale rare' => 'SIR', 'special illustration rare' => 'SIR',
        'shiny ultra rare' => 'SR',
        'hyper rare' => 'HR',
        'black white rare' => 'BWR',
    ];

    /** code, label, short label, order, prestige. Pokémon quick entry never types a rarity: no alias, keyword or hint. */
    private const RARITIES = [
        ['C', 'Commune', 'C', 10, false],
        ['U', 'Peu commune', 'U', 20, false],
        ['R', 'Rare', 'R', 30, false],
        ['RH', 'Holo rare', 'RH', 35, false],
        ['ACE', 'ACE SPEC', 'ACE', 40, false],
        ['RR', 'Double rare', 'RR', 50, false],
        ['UR', 'Ultra rare', 'UR', 60, false],
        ['IR', 'Illustration rare', 'IR', 70, true],
        ['SSR', 'Shiny rare', 'SSR', 75, false],
        ['SIR', 'Illustration spéciale rare', 'SIR', 80, true],
        ['SR', 'Shiny ultra rare', 'SR', 85, true],
        ['HR', 'Hyper rare', 'HR', 90, true],
        ['BWR', 'Black White Rare', 'BWR', 95, true],
    ];

    public function numberFromSourceCode(string $code): string
    {
        return $code;
    }

    public function normalizeName(string $name): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', $name));
    }

    /** A known label (any case, French or English) gives its code, an unknown one a code made from it, none gives null. */
    public function rarityCodeFor(string $sourceRarity): ?RarityCode
    {
        $label = mb_strtolower((string) preg_replace('/\s+/u', ' ', trim($sourceRarity)));
        if ('' === $label) {
            return null;
        }
        $code = self::SOURCE_RARITIES[$label] ?? null;

        return null === $code ? RarityCode::generatedFrom($sourceRarity) : RarityCode::fromString($code);
    }

    public function rarities(): array
    {
        $game = GameCode::fromString(self::GAME);

        return array_map(
            static fn (array $r): Rarity => new Rarity($game, RarityCode::fromString($r[0]), $r[1], $r[2], $r[3], $r[4], '', '', null),
            self::RARITIES,
        );
    }

    public function applySetRules(string $setCode, array $raritiesByNumber): array
    {
        $result = [];
        foreach ($raritiesByNumber as $number => $codes) {
            usort($codes, fn (RarityCode $a, RarityCode $b): int => $this->orderOf($a->toString()) <=> $this->orderOf($b->toString()));
            $result[$number] = $codes;
        }

        return $result;
    }

    public function attributesFrom(array $sourceCard): array
    {
        $attributes = [];
        foreach (self::ATTRIBUTES as $key) {
            if (null !== ($sourceCard[$key] ?? null)) {
                $attributes[$key] = $sourceCard[$key];
            }
        }

        return $attributes;
    }

    public function defaultRarity(): RarityCode
    {
        return RarityCode::fromString('C');
    }

    public function quickEntrySeparators(): string
    {
        return PokemonQuickEntryParser::SEPARATORS;
    }

    public function parseQuickEntry(string $text, QuickEntrySet $set): QuickEntryParse
    {
        return (new PokemonQuickEntryParser())->parse($text, $set);
    }

    public function marketLinks(MarketLinkInput $input): MarketLinks
    {
        if (!\in_array($input->language, MarketLinkInput::LANGUAGES, true)) {
            throw new InvalidMarketLanguage();
        }
        $query = $input->englishName.' '.strtoupper($input->setCode).' '.$input->number;

        return new MarketLinks(
            'https://www.cardmarket.com/fr/Pokemon/Products/Search?searchString='.rawurlencode($input->englishName),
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

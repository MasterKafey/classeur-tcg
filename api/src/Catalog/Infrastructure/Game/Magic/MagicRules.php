<?php

declare(strict_types=1);

namespace App\Catalog\Infrastructure\Game\Magic;

use App\Catalog\Domain\Exception\InvalidMarketLanguage;
use App\Catalog\Domain\GameCode;
use App\Catalog\Domain\MarketLinkInput;
use App\Catalog\Domain\MarketLinks;
use App\Catalog\Domain\Port\GameRules;
use App\Catalog\Domain\QuickEntry\QuickEntryParse;
use App\Catalog\Domain\QuickEntry\QuickEntrySet;
use App\Catalog\Domain\Rarity;
use App\Catalog\Domain\RarityCode;

final class MagicRules implements GameRules
{
    public const GAME = 'magic';

    private const UNKNOWN_ORDER = 900;
    private const FAMILIES = ['creature', 'planeswalker', 'battle', 'instant', 'sorcery', 'artifact', 'enchantment', 'land'];
    private const COLORS = ['w', 'u', 'b', 'r', 'g'];

    /** Source (Scryfall) rarity => code. */
    private const SOURCE_RARITIES = ['common' => 'C', 'uncommon' => 'U', 'rare' => 'R', 'mythic' => 'M', 'special' => 'S', 'bonus' => 'B'];

    /** code, label, short label, order, prestige. Magic quick entry never types a rarity: no alias, keyword or hint. */
    private const RARITIES = [
        ['C', 'Commune', 'C', 10, false],
        ['U', 'Peu commune', 'U', 20, false],
        ['R', 'Rare', 'R', 30, false],
        ['M', 'Mythique', 'M', 40, true],
        ['S', 'Spéciale', 'S', 50, true],
        ['B', 'Bonus', 'B', 60, true],
    ];

    public function numberFromSourceCode(string $code): string
    {
        return $code;
    }

    public function normalizeName(string $name): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', $name));
    }

    public function rarityCodeFor(string $sourceRarity): ?RarityCode
    {
        $code = self::SOURCE_RARITIES[$sourceRarity] ?? null;

        return null === $code ? null : RarityCode::fromString($code);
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
        $type = \is_string($sourceCard['type_line'] ?? null) ? $sourceCard['type_line'] : '';
        $family = 'other';
        foreach (self::FAMILIES as $candidate) {
            if (1 === preg_match('/\b'.$candidate.'\b/i', $type)) {
                $family = $candidate;
                break;
            }
        }

        $colors = \is_array($sourceCard['colors'] ?? null) ? array_map(static fn (mixed $c): string => \is_string($c) ? strtolower($c) : '', $sourceCard['colors']) : [];

        return ['family' => $family, 'tags' => array_values(array_filter(self::COLORS, static fn (string $color): bool => \in_array($color, $colors, true)))];
    }

    public function defaultRarity(): RarityCode
    {
        return RarityCode::fromString('C');
    }

    public function quickEntrySeparators(): string
    {
        return MagicQuickEntryParser::SEPARATORS;
    }

    public function parseQuickEntry(string $text, QuickEntrySet $set): QuickEntryParse
    {
        return (new MagicQuickEntryParser())->parse($text, $set);
    }

    public function marketLinks(MarketLinkInput $input): MarketLinks
    {
        if (!\in_array($input->language, MarketLinkInput::LANGUAGES, true)) {
            throw new InvalidMarketLanguage();
        }
        $query = $input->englishName.' '.strtoupper($input->setCode).' '.$input->number;

        return new MarketLinks(
            'https://www.cardmarket.com/fr/Magic/Products/Search?searchString='.rawurlencode($input->englishName),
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

<?php

declare(strict_types=1);

namespace App\Catalog\Infrastructure\Game\Cyberpunk;

use App\Catalog\Domain\Exception\InvalidMarketLanguage;
use App\Catalog\Domain\GameCode;
use App\Catalog\Domain\MarketLinkInput;
use App\Catalog\Domain\MarketLinks;
use App\Catalog\Domain\Port\GameRules;
use App\Catalog\Domain\QuickEntry\QuickEntryParse;
use App\Catalog\Domain\QuickEntry\QuickEntrySet;
use App\Catalog\Domain\Rarity;
use App\Catalog\Domain\RarityCode;

final class CyberpunkRules implements GameRules
{
    public const GAME = 'cyberpunk';

    private const UNKNOWN_ORDER = 900;
    private const FAMILIES = ['legend', 'unit', 'program', 'gear'];
    /** Deckodex card fields kept as they are when present. The effect text is never stored. */
    private const ATTRIBUTES = ['cost', 'power', 'ram', 'traits', 'keywords'];

    /**
     * code, label (the source's, matched in any case), short label, order, prestige. Quick entry never types a
     * rarity: no alias, keyword or hint.
     */
    private const RARITIES = [
        ['C', 'Common', 'C', 10, false],
        ['U', 'Uncommon', 'U', 20, false],
        ['R', 'Rare', 'R', 30, false],
        ['E', 'Epic', 'E', 40, false],
        ['S', 'Secret', 'S', 50, false],
        ['IO', 'Iconic Other', 'IO', 55, false],
        ['IL', 'Iconic Legend', 'IL', 60, true],
        ['IS', 'Iconic Secret', 'IS', 70, true],
        ['NR', 'Nova Rare', 'NR', 80, true],
    ];

    /**
     * Number of a print in its set, from its Deckodex card id: after the first "-" of a bare card number
     * ("MS01-005A" -> "005A"), else after the first "-" of the suffix, without a "b" before a digit
     * ("MS01-001_b-b141" -> "141", "MS01-005A_r-005b" -> "005B", "MS01-004_preb-002" -> "002").
     */
    public function numberFromSourceCode(string $cardId): string
    {
        $underscore = strpos($cardId, '_');
        $part = false === $underscore ? $cardId : substr($cardId, $underscore + 1);
        $dash = strpos($part, '-');
        $number = false === $dash ? $part : substr($part, $dash + 1);
        if (false !== $underscore) {
            $number = (string) preg_replace('/^b(?=\d)/i', '', $number);
        }

        return strtoupper($number);
    }

    public function normalizeName(string $name): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', $name));
    }

    /** A known label (any case) gives its code, an unknown one a code made from it, none gives null. */
    public function rarityCodeFor(string $label): ?RarityCode
    {
        $normalized = mb_strtolower($this->normalizeName($label));
        if ('' === $normalized) {
            return null;
        }
        foreach (self::RARITIES as $r) {
            if (mb_strtolower($r[1]) === $normalized) {
                return RarityCode::fromString($r[0]);
            }
        }

        return RarityCode::generatedFrom($label);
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

    /**
     * The family is the type of the card (other when unknown), the tags its colour, then the known fields that are
     * present and not null.
     *
     * @param array<mixed> $deckodexCard
     */
    public function attributesFrom(array $deckodexCard): array
    {
        $type = $deckodexCard['type'] ?? null;
        $family = \is_string($type) ? mb_strtolower(trim($type)) : '';
        $color = $deckodexCard['color'] ?? null;

        $attributes = [
            'family' => \in_array($family, self::FAMILIES, true) ? $family : 'other',
            'tags' => \is_string($color) && '' !== $color ? [$color] : [],
        ];
        foreach (self::ATTRIBUTES as $key) {
            if (null !== ($deckodexCard[$key] ?? null)) {
                $attributes[$key] = $deckodexCard[$key];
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
        return CyberpunkQuickEntryParser::SEPARATORS;
    }

    public function parseQuickEntry(string $text, QuickEntrySet $set): QuickEntryParse
    {
        return (new CyberpunkQuickEntryParser())->parse($text, $set);
    }

    /** No Cardmarket search page of the game is known: only eBay. */
    public function marketLinks(MarketLinkInput $input): MarketLinks
    {
        if (!\in_array($input->language, MarketLinkInput::LANGUAGES, true)) {
            throw new InvalidMarketLanguage();
        }

        return new MarketLinks(
            null,
            'https://www.ebay.fr/sch/i.html?LH_Sold=1&LH_Complete=1&_nkw='.rawurlencode('Cyberpunk TCG '.$input->englishName),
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

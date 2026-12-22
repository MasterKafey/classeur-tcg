<?php

declare(strict_types=1);

namespace App\Catalog\Domain\Port;

use App\Catalog\Domain\Exception\InvalidMarketLanguage;
use App\Catalog\Domain\MarketLinkInput;
use App\Catalog\Domain\MarketLinks;
use App\Catalog\Domain\QuickEntry\QuickEntryParse;
use App\Catalog\Domain\QuickEntry\QuickEntrySet;
use App\Catalog\Domain\Rarity;
use App\Catalog\Domain\RarityCode;

/**
 * Everything that is specific to one game and independent of where its data comes from.
 */
interface GameRules
{
    /** Card number inside its set ("MAMO-EN001" -> "001"). */
    public function numberFromSourceCode(string $code): string;

    public function normalizeName(string $name): string;

    /** @return RarityCode|null null when the source value must be ignored */
    public function rarityCodeFor(string $sourceRarity): ?RarityCode;

    /** @return list<Rarity> */
    public function rarities(): array;

    /**
     * Corrects the rarities collected per card number for the set, returned in the same shape,
     * sorted by rarity order.
     *
     * @param array<string, list<RarityCode>> $raritiesByNumber
     *
     * @return array<string, list<RarityCode>>
     */
    public function applySetRules(string $setCode, array $raritiesByNumber): array;

    /**
     * @param array<string, mixed> $sourceCard card as described by the source
     *
     * @return array<string, mixed> game-specific attributes
     */
    public function attributesFrom(array $sourceCard): array;

    /** Rarity of a card for which the source gives none. */
    public function defaultRarity(): RarityCode;

    /** PCRE pattern of the separators between the pieces of a quick-entry text, in the game's syntax. */
    public function quickEntrySeparators(): string;

    /** Reads quick-entry text against the cards of one set, in the game's syntax. */
    public function parseQuickEntry(string $text, QuickEntrySet $set): QuickEntryParse;

    /**
     * Where to look a printing up on the marketplaces.
     *
     * @throws InvalidMarketLanguage
     */
    public function marketLinks(MarketLinkInput $input): MarketLinks;
}

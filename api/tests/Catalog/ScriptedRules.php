<?php

declare(strict_types=1);

namespace App\Tests\Catalog;

use App\Catalog\Domain\MarketLinkInput;
use App\Catalog\Domain\MarketLinks;
use App\Catalog\Domain\Port\GameRules;
use App\Catalog\Domain\QuickEntry\QuickEntryParse;
use App\Catalog\Domain\QuickEntry\QuickEntrySet;
use App\Catalog\Domain\RarityCode;
use App\Catalog\Infrastructure\Game\YuGiOh\YuGiOhRules;

/**
 * The Yu-Gi-Oh! rules, except for the quick entry: the test gives its separators and its reading, and sees the set.
 */
final class ScriptedRules implements GameRules
{
    public ?QuickEntrySet $seenSet = null;

    private readonly YuGiOhRules $inner;

    /**
     * @param \Closure(string, QuickEntrySet): QuickEntryParse $parse
     */
    public function __construct(private readonly \Closure $parse, private readonly string $separators = '/[+\n,;]/u')
    {
        $this->inner = new YuGiOhRules();
    }

    public function numberFromSourceCode(string $code): string
    {
        return $this->inner->numberFromSourceCode($code);
    }

    public function normalizeName(string $name): string
    {
        return $this->inner->normalizeName($name);
    }

    public function rarityCodeFor(string $sourceRarity): ?RarityCode
    {
        return $this->inner->rarityCodeFor($sourceRarity);
    }

    public function rarities(): array
    {
        return $this->inner->rarities();
    }

    public function applySetRules(string $setCode, array $raritiesByNumber): array
    {
        return $this->inner->applySetRules($setCode, $raritiesByNumber);
    }

    public function attributesFrom(array $sourceCard): array
    {
        return $this->inner->attributesFrom($sourceCard);
    }

    public function defaultRarity(): RarityCode
    {
        return $this->inner->defaultRarity();
    }

    public function quickEntrySeparators(): string
    {
        return $this->separators;
    }

    public function parseQuickEntry(string $text, QuickEntrySet $set): QuickEntryParse
    {
        $this->seenSet = $set;

        return ($this->parse)($text, $set);
    }

    public function marketLinks(MarketLinkInput $input): MarketLinks
    {
        return $this->inner->marketLinks($input);
    }
}

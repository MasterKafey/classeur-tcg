<?php

declare(strict_types=1);

namespace App\Catalog\Domain;

/**
 * A rarity of one game. Reference data, refreshed from the game's rules at each synchronisation.
 */
final readonly class Rarity
{
    /** Bounds of the stored texts (catalog_rarity.label VARCHAR(80), short_label VARCHAR(16), quick_hint VARCHAR(32)). */
    public const LABEL_MAX_LENGTH = 80;
    public const SHORT_LABEL_MAX_LENGTH = 16;
    public const QUICK_HINT_MAX_LENGTH = 32;

    /** Unknown rarities come after every known one. */
    public const UNKNOWN_SORT_ORDER = 900;

    /**
     * @param string      $quickAliases regular expression matched against quick-entry text
     * @param string|null $quickHint    what to type in quick entry for this rarity, none for a rarity created on the fly
     */
    public function __construct(
        public GameCode $game,
        public RarityCode $code,
        public string $label,
        public string $shortLabel,
        public int $sortOrder,
        public bool $prestige,
        public string $quickAliases,
        public string $ebayKeyword,
        public ?string $quickHint,
    ) {
    }

    /**
     * A rarity the source names but the game's rules do not know, created on the fly. Its labels are the
     * source's name (the code when there is none), cut to the stored bounds: source names can be long
     * ("Duel Terminal Normal Parallel Rare").
     */
    public static function unknown(GameCode $game, RarityCode $code, ?string $sourceLabel): self
    {
        $label = trim($sourceLabel ?? '');
        if ('' === $label) {
            $label = $code->toString();
        }

        return new self(
            $game,
            $code,
            mb_substr($label, 0, self::LABEL_MAX_LENGTH),
            rtrim(mb_substr($label, 0, self::SHORT_LABEL_MAX_LENGTH)),
            self::UNKNOWN_SORT_ORDER,
            false,
            '',
            '',
            null,
        );
    }
}

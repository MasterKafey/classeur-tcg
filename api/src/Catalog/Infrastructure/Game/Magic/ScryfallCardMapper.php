<?php

declare(strict_types=1);

namespace App\Catalog\Infrastructure\Game\Magic;

use App\Catalog\Domain\Finish;
use App\Catalog\Domain\Port\SourcePrinting;
use App\Catalog\Domain\RarityCode;

/**
 * What the Scryfall format and the demonstration files (which copy it) share: how a card's rarity and finishes
 * become printings.
 */
final readonly class ScryfallCardMapper
{
    /** Scryfall finish => finish of the catalogue. Any other finish is ignored. */
    public const array FINISHES = ['nonfoil' => Finish::Normal, 'foil' => Finish::Foil, 'etched' => Finish::Etched];

    public function __construct(private MagicRules $rules)
    {
    }

    /**
     * One printing per known finish of the card. A rarity the rules do not know gets a generated code, labelled
     * with the name the source gives it; a card without rarity has no printing (the synchronisation gives it the
     * default rarity).
     *
     * @return list<SourcePrinting>
     */
    public function printingsOf(mixed $sourceRarity, mixed $sourceFinishes): array
    {
        if (!\is_string($sourceRarity) || !\is_array($sourceFinishes)) {
            return [];
        }
        $rarity = $this->rules->rarityCodeFor($sourceRarity) ?? RarityCode::generatedFrom($sourceRarity);
        if (null === $rarity) {
            return [];
        }

        $printings = [];
        foreach ($sourceFinishes as $sourceFinish) {
            $finish = \is_string($sourceFinish) ? self::FINISHES[$sourceFinish] ?? null : null;
            if (null !== $finish) {
                $printings[] = new SourcePrinting($rarity, $finish, $sourceRarity);
            }
        }

        return $printings;
    }
}

<?php

declare(strict_types=1);

namespace App\Catalog\Infrastructure\Game\YuGiOh;

use App\Catalog\Application\Exception\ImageUnavailable;
use App\Catalog\Domain\Port\PrintingImageSource;

/**
 * Synthetic images per printing (CATALOG_SOURCE=fixture): only the Secret Rare of DEMO1 006 has one, the generated
 * placeholder. The card is found by its English name in DEMO1.json. Never touches the network.
 */
final readonly class FixturePrintingImageSource implements PrintingImageSource
{
    private const SET = 'DEMO1';
    private const NUMBER = '006';
    private const RARITY = 'SCR';

    public function __construct(
        private string $directory,
    ) {
    }

    public function imageUrls(string $setCode, string $englishName, array $rarities): array
    {
        if (self::SET !== $setCode || self::NUMBER !== $this->numberOf($englishName)) {
            return [];
        }

        foreach ($rarities as $rarity) {
            if (self::RARITY === $rarity->toString()) {
                return [self::RARITY => 'file://'.$this->directory.'/placeholder.jpg'];
            }
        }

        return [];
    }

    private function numberOf(string $englishName): ?string
    {
        $content = file_get_contents($this->directory.'/'.self::SET.'.json');
        if (false === $content) {
            throw new ImageUnavailable('unreadable fixture');
        }
        try {
            $cards = json_decode($content, true, 512, \JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw new ImageUnavailable('invalid fixture', previous: $e);
        }

        foreach (\is_array($cards) ? $cards : [] as $card) {
            if (\is_array($card) && \is_array($card['names'] ?? null) && $englishName === ($card['names']['en'] ?? null)) {
                return \is_string($card['number'] ?? null) ? $card['number'] : null;
            }
        }

        return null;
    }
}

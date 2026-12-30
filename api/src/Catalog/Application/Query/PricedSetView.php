<?php

declare(strict_types=1);

namespace App\Catalog\Application\Query;

/**
 * A followed set whose content is ready: the sets that are worth pricing.
 */
final readonly class PricedSetView
{
    public function __construct(
        public string $setId,
        public string $game,
        public string $setCode,
        /** Region of the cards of a set added on demand (JP...); null for the sets of the game's own source. */
        public ?string $region = null,
    ) {
    }

    /** Cards of an Asian region (OCG): never priced like the English cards of the same names. */
    public function isAsian(): bool
    {
        return \in_array($this->region, self::ASIAN_REGIONS, true);
    }

    /** The OCG regions of Yugipedia: Japanese, Asian-English, Asian-Japanese, Korean, Chinese. */
    public const ASIAN_REGIONS = ['JP', 'JA', 'AE', 'KR', 'TC', 'SC'];
}

<?php

declare(strict_types=1);

namespace App\Tests\Unit\Catalog\Game\Magic;

use App\Catalog\Domain\Exception\InvalidMarketLanguage;
use App\Catalog\Domain\GameCode;
use App\Catalog\Domain\MarketLinkInput;
use App\Catalog\Domain\Rarity;
use App\Catalog\Domain\RarityCode;
use App\Catalog\Infrastructure\Game\Magic\MagicRules;
use PHPUnit\Framework\TestCase;

final class MagicMarketLinksTest extends TestCase
{
    private function rarity(): Rarity
    {
        return (new MagicRules())->rarities()[0];
    }

    public function test_links_of_a_name_with_an_apostrophe_and_spaces(): void
    {
        $links = (new MagicRules())->marketLinks(new MarketLinkInput('clb', '123a', "Urza's Saga", 'fr', $this->rarity()));

        self::assertSame('https://www.cardmarket.com/fr/Magic/Products/Search?searchString=Urza%27s%20Saga', $links->cardmarketUrl);
        self::assertSame('https://www.ebay.fr/sch/i.html?LH_Sold=1&LH_Complete=1&_nkw=Urza%27s%20Saga%20CLB%20123a', $links->ebayUrl);
    }

    public function test_every_language_gives_the_same_links(): void
    {
        $rules = new MagicRules();
        $fr = $rules->marketLinks(new MarketLinkInput('CLB', '1', 'Island', 'fr', $this->rarity()));

        foreach (MarketLinkInput::LANGUAGES as $language) {
            self::assertEquals($fr, $rules->marketLinks(new MarketLinkInput('CLB', '1', 'Island', $language, $this->rarity())), $language);
        }
    }

    public function test_the_rarity_is_not_part_of_the_search(): void
    {
        $unknown = Rarity::unknown(GameCode::fromString('magic'), RarityCode::fromString('X-odd'), 'Odd');

        $links = (new MagicRules())->marketLinks(new MarketLinkInput('CLB', '1', 'Island', 'en', $unknown));

        self::assertStringEndsWith('_nkw=Island%20CLB%201', $links->ebayUrl);
    }

    public function test_a_language_outside_the_six_is_refused(): void
    {
        $this->expectException(InvalidMarketLanguage::class);

        (new MagicRules())->marketLinks(new MarketLinkInput('CLB', '1', 'Island', 'jp', $this->rarity()));
    }
}

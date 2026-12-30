<?php

declare(strict_types=1);

namespace App\Tests\Unit\Catalog\Game\YuGiOh;

use App\Catalog\Domain\Exception\InvalidMarketLanguage;
use App\Catalog\Domain\GameCode;
use App\Catalog\Domain\MarketLinkInput;
use App\Catalog\Domain\Rarity;
use App\Catalog\Domain\RarityCode;
use App\Catalog\Infrastructure\Game\YuGiOh\YuGiOhRules;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class YuGiOhMarketLinksTest extends TestCase
{
    private function rarity(string $code): Rarity
    {
        foreach (new YuGiOhRules()->rarities() as $rarity) {
            if ($rarity->code->toString() === $code) {
                return $rarity;
            }
        }

        throw new \LogicException('unknown rarity');
    }

    public function test_links_of_mamo_034_in_french_secret_rare(): void
    {
        $links = new YuGiOhRules()->marketLinks(new MarketLinkInput('MAMO', '034', 'Dark Magician', 'fr', $this->rarity('SCR')));

        self::assertSame('https://www.ebay.fr/sch/i.html?LH_Sold=1&LH_Complete=1&_nkw=MAMO-FR034%20secret%20rare', $links->ebayUrl);
        self::assertSame('https://www.cardmarket.com/fr/YuGiOh/Products/Search?searchString=Dark%20Magician', $links->cardmarketUrl);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function languagePrefixes(): iterable
    {
        yield 'fr' => ['fr', 'FR'];
        yield 'en' => ['en', 'EN'];
        yield 'de' => ['de', 'DE'];
        yield 'it' => ['it', 'IT'];
        yield 'es' => ['es', 'SP'];
        yield 'pt' => ['pt', 'PT'];
    }

    #[DataProvider('languagePrefixes')]
    public function test_the_language_prefix(string $language, string $prefix): void
    {
        $links = new YuGiOhRules()->marketLinks(new MarketLinkInput('MAMO', '034', 'Dark Magician', $language, $this->rarity('SCR')));

        self::assertStringEndsWith('_nkw=MAMO-'.$prefix.'034%20secret%20rare', $links->ebayUrl);
    }

    public function test_an_empty_keyword_leaves_no_trailing_space(): void
    {
        $unknown = Rarity::unknown(GameCode::fromString('yugioh'), RarityCode::fromString('X-odd'), 'Odd');

        $links = new YuGiOhRules()->marketLinks(new MarketLinkInput('LOB', '001', 'Blue-Eyes White Dragon', 'en', $unknown));

        self::assertStringEndsWith('_nkw=LOB-EN001', $links->ebayUrl);
        self::assertNotNull($links->cardmarketUrl);
        self::assertStringEndsWith('searchString=Blue-Eyes%20White%20Dragon', $links->cardmarketUrl);
    }

    public function test_a_language_outside_the_six_is_refused(): void
    {
        $this->expectException(InvalidMarketLanguage::class);

        new YuGiOhRules()->marketLinks(new MarketLinkInput('MAMO', '034', 'Dark Magician', 'jp', $this->rarity('SCR')));
    }
}

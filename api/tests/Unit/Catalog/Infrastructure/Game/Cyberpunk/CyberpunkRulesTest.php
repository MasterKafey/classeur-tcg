<?php

declare(strict_types=1);

namespace App\Tests\Unit\Catalog\Infrastructure\Game\Cyberpunk;

use App\Catalog\Domain\Exception\InvalidMarketLanguage;
use App\Catalog\Domain\MarketLinkInput;
use App\Catalog\Domain\Rarity;
use App\Catalog\Infrastructure\Game\Cyberpunk\CyberpunkRules;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CyberpunkRulesTest extends TestCase
{
    public function test_the_rarities(): void
    {
        $rows = array_map(static fn (Rarity $r): array => [
            $r->game->toString(), $r->code->toString(), $r->label, $r->shortLabel, $r->sortOrder, $r->prestige, $r->quickAliases, $r->ebayKeyword, $r->quickHint,
        ], (new CyberpunkRules())->rarities());

        self::assertSame([
            ['cyberpunk', 'C', 'Common', 'C', 10, false, '', '', null],
            ['cyberpunk', 'U', 'Uncommon', 'U', 20, false, '', '', null],
            ['cyberpunk', 'R', 'Rare', 'R', 30, false, '', '', null],
            ['cyberpunk', 'E', 'Epic', 'E', 40, false, '', '', null],
            ['cyberpunk', 'S', 'Secret', 'S', 50, false, '', '', null],
            ['cyberpunk', 'IO', 'Iconic Other', 'IO', 55, false, '', '', null],
            ['cyberpunk', 'IL', 'Iconic Legend', 'IL', 60, true, '', '', null],
            ['cyberpunk', 'IS', 'Iconic Secret', 'IS', 70, true, '', '', null],
            ['cyberpunk', 'NR', 'Nova Rare', 'NR', 80, true, '', '', null],
        ], $rows);
    }

    /**
     * @return iterable<string, array{string, ?string}>
     */
    public static function sourceRarities(): iterable
    {
        yield 'Common' => ['Common', 'C'];
        yield 'Uncommon' => ['Uncommon', 'U'];
        yield 'Rare' => ['Rare', 'R'];
        yield 'Epic' => ['Epic', 'E'];
        yield 'Secret' => ['Secret', 'S'];
        yield 'Iconic Other' => ['Iconic Other', 'IO'];
        yield 'Iconic Legend' => ['Iconic Legend', 'IL'];
        yield 'iconic legend' => ['iconic legend', 'IL'];
        yield 'Iconic Secret' => ['Iconic Secret', 'IS'];
        yield 'Nova Rare' => ['Nova Rare', 'NR'];
        yield 'unknown label' => ['Mythic Chrome', 'X-mythic-chrome'];
        yield 'empty label' => ['', null];
    }

    #[DataProvider('sourceRarities')]
    public function test_source_rarity_labels(string $label, ?string $code): void
    {
        self::assertSame($code, (new CyberpunkRules())->rarityCodeFor($label)?->toString());
    }

    public function test_the_default_rarity_is_common(): void
    {
        self::assertSame('C', (new CyberpunkRules())->defaultRarity()->toString());
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function cardIds(): iterable
    {
        yield 'lettered card number' => ['MS01-005A', '005A'];
        yield 'iconic art' => ['MS01-001_r-141', '141'];
        yield 'beta of an iconic art' => ['MS01-001_b-b141', '141'];
        yield 'alternative art' => ['MS01-005A_r-005b', '005B'];
        yield 'beta reprint in a starter deck' => ['MS01-047_sd01b-b003', '003'];
        yield 'pre-release beta' => ['MS01-004_preb-002', '002'];
        yield 'beta of a lettered number' => ['MS01-005A_b-b005a', '005A'];
        yield 'lettered promo card number' => ['PRM01-004A', '004A'];
    }

    #[DataProvider('cardIds')]
    public function test_number_from_the_print_card_id(string $cardId, string $number): void
    {
        self::assertSame($number, (new CyberpunkRules())->numberFromSourceCode($cardId));
    }

    public function test_attributes_of_a_real_card(): void
    {
        /** @var array{cards: list<array<string, mixed>>} $payload */
        $payload = json_decode((string) file_get_contents(__DIR__.'/../../../../../Fixtures/deckodex/cards.json'), true);
        $card = array_values(array_filter($payload['cards'], static fn (array $c): bool => 'MS01-001' === $c['cardNumber']))[0];

        self::assertSame(
            ['family' => 'legend', 'tags' => ['red'], 'cost' => 9, 'power' => 9, 'ram' => 2, 'traits' => ['Arasaka', 'Merc'], 'keywords' => ['Go Solo', 'Sell']],
            (new CyberpunkRules())->attributesFrom($card),
        );
    }

    public function test_attributes_of_an_unknown_type_without_colour_nor_cost(): void
    {
        self::assertSame(
            ['family' => 'other', 'tags' => [], 'ram' => 1],
            (new CyberpunkRules())->attributesFrom(['cardNumber' => 'EDG-003', 'name' => 'X', 'type' => 'Agent', 'color' => null, 'cost' => null, 'ram' => 1, 'effect' => 'text']),
        );
    }

    public function test_market_links_have_no_cardmarket_page(): void
    {
        $rules = new CyberpunkRules();
        $links = $rules->marketLinks(new MarketLinkInput('cpd', '001', 'Neon Courier', 'fr', $rules->rarities()[0]));

        self::assertNull($links->cardmarketUrl);
        self::assertSame('https://www.ebay.fr/sch/i.html?LH_Sold=1&LH_Complete=1&_nkw=Cyberpunk%20TCG%20Neon%20Courier', $links->ebayUrl);
    }

    public function test_market_links_refuse_a_language_outside_the_six(): void
    {
        $rules = new CyberpunkRules();

        $this->expectException(InvalidMarketLanguage::class);

        $rules->marketLinks(new MarketLinkInput('cpd', '001', 'Neon Courier', 'jp', $rules->rarities()[0]));
    }
}

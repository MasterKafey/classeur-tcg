<?php

declare(strict_types=1);

namespace App\Tests\Unit\Catalog\Application;

use App\Catalog\Application\Query\GetPrintingLinks;
use App\Catalog\Application\Query\GetPrintingLinksHandler;
use App\Catalog\Application\Query\PrintingLinks;
use App\Catalog\Domain\Card;
use App\Catalog\Domain\CardId;
use App\Catalog\Domain\Exception\InvalidMarketLanguage;
use App\Catalog\Domain\Exception\PrintingNotFound;
use App\Catalog\Domain\Finish;
use App\Catalog\Domain\GameCode;
use App\Catalog\Domain\LocalizedNames;
use App\Catalog\Domain\PrintingId;
use App\Catalog\Domain\RarityCode;
use App\Catalog\Domain\Set;
use App\Catalog\Domain\SetId;
use App\Catalog\Infrastructure\Game\TaggedGameRegistry;
use App\Catalog\Infrastructure\Game\YuGiOh\YuGiOhRules;
use App\Tests\Catalog\FakeGameModule;
use App\Tests\Catalog\InMemory\InMemoryCardRepository;
use App\Tests\Catalog\InMemory\InMemoryRarityRepository;
use App\Tests\Catalog\InMemory\InMemorySetRepository;
use PHPUnit\Framework\TestCase;

final class GetPrintingLinksHandlerTest extends TestCase
{
    private GetPrintingLinksHandler $handler;
    private PrintingId $printingId;

    protected function setUp(): void
    {
        $game = GameCode::fromString('yugioh');
        $sets = new InMemorySetRepository();
        $rarities = new InMemoryRarityRepository();
        $rarities->upsertAll($game, new YuGiOhRules()->rarities());
        $cards = new InMemoryCardRepository($sets, $rarities);
        $set = Set::list(SetId::generate(), $game, 'MAMO', 'Magnificent Mavens', null, 1, 'ref', new \DateTimeImmutable('2026-01-01 00:00:00+00:00'));
        $sets->save($set);
        $card = Card::create(CardId::generate(), $set->id(), '034', LocalizedNames::fromArray(['en' => 'Dark Magician', 'fr' => 'Magicien Sombre']), [], '1');
        $printing = $card->addPrinting(RarityCode::fromString('SCR'), Finish::Normal);
        $cards->save($card);
        self::assertNotNull($printing);
        $this->printingId = $printing->id();
        $this->handler = new GetPrintingLinksHandler($cards, new TaggedGameRegistry([new FakeGameModule()]));
    }

    public function test_links_use_the_english_name(): void
    {
        $links = ($this->handler)(new GetPrintingLinks($this->printingId->toString(), 'fr'));

        self::assertEquals(new PrintingLinks(
            'https://www.cardmarket.com/fr/YuGiOh/Products/Search?searchString=Dark%20Magician',
            'https://www.ebay.fr/sch/i.html?LH_Sold=1&LH_Complete=1&_nkw=MAMO-FR034%20secret%20rare',
        ), $links);
    }

    public function test_unknown_or_malformed_printing_is_not_found(): void
    {
        foreach ([PrintingId::generate()->toString(), 'nope'] as $id) {
            try {
                ($this->handler)(new GetPrintingLinks($id, 'fr'));
                self::fail('expected PrintingNotFound');
            } catch (PrintingNotFound) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_a_language_outside_the_six_is_refused(): void
    {
        $this->expectException(InvalidMarketLanguage::class);

        ($this->handler)(new GetPrintingLinks($this->printingId->toString(), 'jp'));
    }
}

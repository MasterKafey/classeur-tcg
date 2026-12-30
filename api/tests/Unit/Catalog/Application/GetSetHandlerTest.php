<?php

declare(strict_types=1);

namespace App\Tests\Unit\Catalog\Application;

use App\Catalog\Application\FrenchEditions;
use App\Catalog\Application\Query\GetSet;
use App\Catalog\Application\Query\GetSetHandler;
use App\Catalog\Application\Query\SetSummary;
use App\Catalog\Domain\Card;
use App\Catalog\Domain\CardId;
use App\Catalog\Domain\Exception\SetNotFound;
use App\Catalog\Domain\Finish;
use App\Catalog\Domain\GameCode;
use App\Catalog\Domain\LocalizedNames;
use App\Catalog\Domain\RarityCode;
use App\Catalog\Domain\RegionalCodes;
use App\Catalog\Domain\RegionalNumbering;
use App\Catalog\Domain\Set;
use App\Catalog\Domain\SetId;
use App\Catalog\Infrastructure\Game\YuGiOh\YuGiOhRules;
use App\Tests\Catalog\InMemory\InMemoryCardRepository;
use App\Tests\Catalog\InMemory\InMemoryPrintingImageRepository;
use App\Tests\Catalog\InMemory\InMemoryRarityRepository;
use App\Tests\Catalog\InMemory\InMemoryRegionalNumberingRepository;
use App\Tests\Catalog\InMemory\InMemorySetRepository;
use PHPUnit\Framework\TestCase;

final class GetSetHandlerTest extends TestCase
{
    private InMemorySetRepository $sets;
    private InMemoryCardRepository $cards;
    private InMemoryRarityRepository $rarities;
    private InMemoryPrintingImageRepository $printingImages;
    private InMemoryRegionalNumberingRepository $numberings;
    private GetSetHandler $handler;

    protected function setUp(): void
    {
        $this->sets = new InMemorySetRepository();
        $this->cards = new InMemoryCardRepository();
        $this->rarities = new InMemoryRarityRepository();
        $this->printingImages = new InMemoryPrintingImageRepository($this->cards);
        $this->rarities->upsertAll(GameCode::fromString('yugioh'), (new YuGiOhRules())->rarities());
        $this->numberings = new InMemoryRegionalNumberingRepository();
        $this->handler = new GetSetHandler($this->sets, $this->cards, $this->rarities, $this->printingImages, new FrenchEditions($this->sets, $this->cards, $this->numberings));
    }

    public function test_detail_lists_cards_in_natural_order_with_printings_by_rarity_order(): void
    {
        $set = Set::list(SetId::generate(), GameCode::fromString('yugioh'), 'MAMO', 'Magnificent Mavens', new \DateTimeImmutable('2022-11-17'), 100, 'ref', new \DateTimeImmutable('2026-01-01 00:00:00+00:00'));
        $set->markSyncing(new \DateTimeImmutable('2026-01-01 00:00:00+00:00'));
        $set->markReady(new \DateTimeImmutable('2026-01-01'));
        $this->sets->save($set);
        foreach (['A10', 'A2', '010', '002', '1000', '001'] as $number) {
            $this->cards->save(Card::create(CardId::generate(), $set->id(), $number, LocalizedNames::fromArray(['en' => 'Card '.$number]), [], $number));
        }
        $rich = Card::create(CardId::generate(), $set->id(), '20', LocalizedNames::fromArray(['en' => 'Rich', 'fr' => 'Riche']), ['family' => 'monster', 'tags' => ['effect']], 'x');
        $rich->attachImage('yugioh/MAMO/20.jpg');
        $odd = $rich->addPrinting(RarityCode::fromString('X-odd'), Finish::Normal);
        $ghost = $rich->addPrinting(RarityCode::fromString('GR'), Finish::Normal);
        $common = $rich->addPrinting(RarityCode::fromString('C'), Finish::Foil);
        $secret = $rich->addPrinting(RarityCode::fromString('SCR'), Finish::Normal);
        self::assertNotNull($odd);
        self::assertNotNull($ghost);
        self::assertNotNull($common);
        self::assertNotNull($secret);
        $this->cards->save($rich);
        $this->printingImages->attach($secret->id(), 'yugioh/MAMO/20-SCR.jpg');

        $detail = ($this->handler)(new GetSet($set->id()->toString()));

        self::assertEquals(new SetSummary($set->id()->toString(), 'yugioh', 'MAMO', 'Magnificent Mavens', '2022-11-17', 100, 'ready'), $detail->summary);
        self::assertSame(['001', '002', '010', '20', '1000', 'A2', 'A10'], array_column($detail->cards, 'number'));
        self::assertSame([
            'id' => $rich->id()->toString(),
            'number' => '20',
            'names' => ['en' => 'Rich', 'fr' => 'Riche'],
            'attributes' => ['family' => 'monster', 'tags' => ['effect']],
            'imageKey' => 'yugioh/MAMO/20.jpg',
            'printings' => [
                ['id' => $common->id()->toString(), 'rarity' => ['code' => 'C', 'label' => 'Commune', 'shortLabel' => 'Commune', 'prestige' => false, 'quickHint' => 'c'], 'finish' => 'foil', 'imageKey' => null],
                ['id' => $secret->id()->toString(), 'rarity' => ['code' => 'SCR', 'label' => 'Rare Secrète', 'shortLabel' => 'Secrète', 'prestige' => false, 'quickHint' => 'sr'], 'finish' => 'normal', 'imageKey' => 'yugioh/MAMO/20-SCR.jpg'],
                ['id' => $ghost->id()->toString(), 'rarity' => ['code' => 'GR', 'label' => 'Ghost Rare', 'shortLabel' => 'Ghost', 'prestige' => true, 'quickHint' => 'ghost'], 'finish' => 'normal', 'imageKey' => null],
                ['id' => $odd->id()->toString(), 'rarity' => ['code' => 'X-odd', 'label' => 'X-odd', 'shortLabel' => 'X-odd', 'prestige' => false, 'quickHint' => null], 'finish' => 'normal', 'imageKey' => null],
            ],
        ], $detail->cards[3]);
        self::assertNull($detail->cards[0]['imageKey']);
        self::assertSame([], $detail->cards[0]['printings']);
    }

    public function test_printings_of_the_same_rarity_order_are_sorted_by_code_then_finish(): void
    {
        $set = Set::list(SetId::generate(), GameCode::fromString('yugioh'), 'LOB', 'LOB', null, 1, 'ref', new \DateTimeImmutable('2026-01-01 00:00:00+00:00'));
        $this->sets->save($set);
        $card = Card::create(CardId::generate(), $set->id(), '001', LocalizedNames::fromArray(['en' => 'Card']), [], '1');
        $card->addPrinting(RarityCode::fromString('X-b'), Finish::Normal);
        $card->addPrinting(RarityCode::fromString('X-a'), Finish::Normal);
        $card->addPrinting(RarityCode::fromString('R'), Finish::Normal);
        $card->addPrinting(RarityCode::fromString('R'), Finish::Foil);
        $this->cards->save($card);

        $detail = ($this->handler)(new GetSet($set->id()->toString()));

        self::assertSame(
            ['R:foil', 'R:normal', 'X-a:normal', 'X-b:normal'],
            array_map(static fn (array $p): string => $p['rarity']['code'].':'.$p['finish'], $detail->cards[0]['printings']),
        );
        self::assertNull($detail->summary->releaseDate);
        self::assertSame('listed', $detail->summary->status);
    }

    public function test_detail_gives_the_french_edition_and_keeps_the_order_of_the_set(): void
    {
        $set = Set::list(SetId::generate(), GameCode::fromString('yugioh'), 'SDK', 'Starter Deck: Kaiba', null, 3, 'ref', new \DateTimeImmutable('2026-01-01 00:00:00+00:00'));
        $set->markSyncing(new \DateTimeImmutable('2026-01-01 00:00:00+00:00'));
        $set->markReady(new \DateTimeImmutable('2026-01-01 00:00:00+00:00'));
        $set->changeRegionalCodes(RegionalCodes::fromArray(['fr' => 'DDK']));
        $this->sets->save($set);
        foreach (['001', '002', '003'] as $number) {
            $this->cards->save(Card::create(CardId::generate(), $set->id(), $number, LocalizedNames::fromArray(['en' => 'Card '.$number]), [], $number));
        }
        $this->numberings->save($set->id(), RegionalNumbering::fromArray(['DDK-F' => ['001' => '001', '002' => '003']]));

        $detail = ($this->handler)(new GetSet($set->id()->toString()));

        self::assertNotNull($detail->frenchEdition);
        self::assertSame('DDK', $detail->frenchEdition->code);
        self::assertSame(2, $detail->frenchEdition->cardCount);
        self::assertSame(['001', '002', '003'], array_column($detail->cards, 'number'));
        self::assertSame(['F001', null, 'F002'], array_column($detail->toPayload('/')['cards'], 'frenchNumber'));
    }

    public function test_detail_of_a_set_without_french_numbering_has_no_french_edition(): void
    {
        $set = Set::list(SetId::generate(), GameCode::fromString('yugioh'), 'MAMO', 'MAMO', null, 1, 'ref', new \DateTimeImmutable('2026-01-01 00:00:00+00:00'));
        $this->sets->save($set);

        self::assertNull(($this->handler)(new GetSet($set->id()->toString()))->frenchEdition);
    }

    public function test_unknown_or_malformed_set_is_not_found(): void
    {
        try {
            ($this->handler)(new GetSet(SetId::generate()->toString()));
            self::fail('expected SetNotFound');
        } catch (SetNotFound) {
        }

        $this->expectException(SetNotFound::class);
        ($this->handler)(new GetSet('nope'));
    }
}

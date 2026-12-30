<?php

declare(strict_types=1);

namespace App\Tests\Unit\Catalog\Application;

use App\Catalog\Application\Query\ParseQuickEntry;
use App\Catalog\Application\Query\ParseQuickEntryHandler;
use App\Catalog\Domain\Card;
use App\Catalog\Domain\CardId;
use App\Catalog\Domain\Exception\QuickEntryTooLong;
use App\Catalog\Domain\Exception\SetNotFound;
use App\Catalog\Domain\Finish;
use App\Catalog\Domain\GameCode;
use App\Catalog\Domain\LocalizedNames;
use App\Catalog\Domain\QuickEntry\QuickEntryLine;
use App\Catalog\Domain\QuickEntry\QuickEntryParse;
use App\Catalog\Domain\RarityCode;
use App\Catalog\Domain\RegionalCodes;
use App\Catalog\Domain\RegionalNumbering;
use App\Catalog\Domain\Set;
use App\Catalog\Domain\SetId;
use App\Catalog\Infrastructure\Game\TaggedGameRegistry;
use App\Catalog\Infrastructure\Game\YuGiOh\YuGiOhRules;
use App\Catalog\Infrastructure\Persistence\RepositoryQuickEntryContents;
use App\Tests\Catalog\FakeGameModule;
use App\Tests\Catalog\InMemory\InMemoryCardRepository;
use App\Tests\Catalog\InMemory\InMemoryRarityRepository;
use App\Tests\Catalog\InMemory\InMemoryRegionalNumberingRepository;
use App\Tests\Catalog\InMemory\InMemorySetRepository;
use App\Tests\Catalog\ScriptedRules;
use PHPUnit\Framework\TestCase;

final class ParseQuickEntryHandlerTest extends TestCase
{
    private InMemorySetRepository $sets;
    private InMemoryCardRepository $cards;
    private InMemoryRarityRepository $rarities;
    private InMemoryRegionalNumberingRepository $numberings;
    private ParseQuickEntryHandler $handler;

    protected function setUp(): void
    {
        $this->sets = new InMemorySetRepository();
        $this->cards = new InMemoryCardRepository();
        $this->rarities = new InMemoryRarityRepository();
        $this->numberings = new InMemoryRegionalNumberingRepository();
        $this->rarities->upsertAll(GameCode::fromString('yugioh'), (new YuGiOhRules())->rarities());
        $this->handler = $this->handlerWith(new FakeGameModule());
    }

    private function handlerWith(FakeGameModule $module): ParseQuickEntryHandler
    {
        return new ParseQuickEntryHandler($this->sets, new RepositoryQuickEntryContents($this->cards), $this->rarities, new TaggedGameRegistry([$module]), $this->numberings);
    }

    private function set(): Set
    {
        $set = Set::list(SetId::generate(), GameCode::fromString('yugioh'), 'MAMO', 'Magnificent Mavens', null, 3, 'ref', new \DateTimeImmutable('2026-01-01 00:00:00+00:00'));
        $this->sets->save($set);

        return $set;
    }

    /**
     * @param list<array{0: string, 1: Finish}> $versions
     */
    private function card(Set $set, string $number, array $versions): Card
    {
        $card = Card::create(CardId::generate(), $set->id(), $number, LocalizedNames::fromArray(['en' => 'Card '.$number, 'fr' => 'Carte '.$number]), [], $number);
        foreach ($versions as [$rarity, $finish]) {
            $card->addPrinting(RarityCode::fromString($rarity), $finish);
        }
        $this->cards->save($card);

        return $card;
    }

    private function printingId(Card $card, string $rarity, Finish $finish = Finish::Normal): string
    {
        foreach ($card->printings() as $printing) {
            if ($printing->rarity()->toString() === $rarity && $printing->finish() === $finish) {
                return $printing->id()->toString();
            }
        }
        self::fail('No such printing.');
    }

    public function test_parse_maps_lines_to_printing_ids_and_card_names(): void
    {
        $set = $this->set();
        $first = $this->card($set, '034', [['SCR', Finish::Normal], ['C', Finish::Normal]]);
        $second = $this->card($set, '003', [['SR', Finish::Normal]]);

        $result = ($this->handler)(new ParseQuickEntry($set->id()->toString(), "034*2+1sr\n003 super+zzz"));

        self::assertSame([
            [
                'printingId' => $this->printingId($first, 'C'),
                'cardId' => $first->id()->toString(),
                'number' => '034',
                'rarityCode' => 'C',
                'rarityShortLabel' => 'Commune',
                'quantity' => 2,
                'finish' => 'normal',
                'cardNames' => ['en' => 'Card 034', 'fr' => 'Carte 034'],
            ],
            [
                'printingId' => $this->printingId($first, 'SCR'),
                'cardId' => $first->id()->toString(),
                'number' => '034',
                'rarityCode' => 'SCR',
                'rarityShortLabel' => 'Secrète',
                'quantity' => 1,
                'finish' => 'normal',
                'cardNames' => ['en' => 'Card 034', 'fr' => 'Carte 034'],
            ],
            [
                'printingId' => $this->printingId($second, 'SR'),
                'cardId' => $second->id()->toString(),
                'number' => '003',
                'rarityCode' => 'SR',
                'rarityShortLabel' => 'Super',
                'quantity' => 1,
                'finish' => 'normal',
                'cardNames' => ['en' => 'Card 003', 'fr' => 'Carte 003'],
            ],
        ], $result->lines);
        self::assertSame([['token' => 'zzz', 'reason' => 'unknown_number']], $result->rejected);
    }

    public function test_a_number_printed_on_a_french_card_resolves_the_english_card_of_the_set(): void
    {
        $set = Set::list(SetId::generate(), GameCode::fromString('yugioh'), 'LOB', 'Legend of Blue Eyes White Dragon', null, 126, 'ref', new \DateTimeImmutable('2026-01-01 00:00:00+00:00'));
        $set->changeRegionalCodes(RegionalCodes::fromArray(['fr' => 'LDD', 'it' => 'LDD']));
        $set->markSyncing(new \DateTimeImmutable('2026-12-31 00:00:00+00:00'));
        $set->markReady(new \DateTimeImmutable('2026-12-31 00:00:00+00:00'));
        $this->sets->save($set);
        $this->numberings->save($set->id(), RegionalNumbering::fromArray(['LDD-F' => ['002' => '004']]));
        $skull = $this->card($set, '004', [['C', Finish::Normal]]);
        $this->card($set, '002', [['C', Finish::Normal]]);

        $result = ($this->handler)(new ParseQuickEntry($set->id()->toString(), 'LDD-F002*2 + LDD-I002'));

        self::assertCount(1, $result->lines);
        self::assertSame('004', $result->lines[0]['number']);
        self::assertSame($this->printingId($skull, 'C'), $result->lines[0]['printingId']);
        self::assertSame(2, $result->lines[0]['quantity']);
        self::assertSame([['token' => 'LDD-I002', 'reason' => 'regional_number_unverified']], $result->rejected);
    }

    /**
     * LOB merged with the old numbering (Dark Magician on 003...): the regional numbering points at the corrected
     * numbers, so it is not used until the content is synchronised again.
     */
    public function test_a_regional_number_is_refused_while_the_content_has_the_old_numbering(): void
    {
        $set = Set::list(SetId::generate(), GameCode::fromString('yugioh'), 'LOB', 'Legend of Blue Eyes White Dragon', null, 126, 'ref', new \DateTimeImmutable('2026-01-01 00:00:00+00:00'));
        $set->changeRegionalCodes(RegionalCodes::fromArray(['fr' => 'LDD']));
        $set->markSyncing(new \DateTimeImmutable('2026-12-01 00:00:00+00:00'));
        $set->markReady(new \DateTimeImmutable('2026-12-01 00:00:00+00:00'));
        new \ReflectionProperty(Set::class, 'contentNumbering')->setValue($set, 1);
        $this->sets->save($set);
        $this->numberings->save($set->id(), RegionalNumbering::fromArray(['LDD-F' => ['002' => '004']]));
        $this->card($set, '004', [['C', Finish::Normal]]);
        $this->card($set, '002', [['C', Finish::Normal]]);

        $result = ($this->handler)(new ParseQuickEntry($set->id()->toString(), 'LDD-F002 + LOB-E002 + 002'));

        self::assertSame(['002'], array_column($result->lines, 'number'), 'the plain number keeps its meaning');
        self::assertSame([
            ['token' => 'LDD-F002', 'reason' => 'regional_number_unverified'],
            ['token' => 'LOB-E002', 'reason' => 'regional_number_unverified'],
        ], $result->rejected);
    }

    public function test_line_resolves_the_printing_of_its_finish(): void
    {
        $set = $this->set();
        $card = $this->card($set, '001', [['R', Finish::Normal], ['R', Finish::Foil]]);
        $rules = new ScriptedRules(static fn (): QuickEntryParse => new QuickEntryParse([new QuickEntryLine('001', RarityCode::fromString('R'), 2, Finish::Foil)], []));

        $result = $this->handlerWith(new FakeGameModule(rules: $rules))(new ParseQuickEntry($set->id()->toString(), 'x'));

        self::assertSame($this->printingId($card, 'R', Finish::Foil), $result->lines[0]['printingId']);
        self::assertSame('foil', $result->lines[0]['finish']);
        self::assertSame(2, $result->lines[0]['quantity']);
    }

    public function test_quick_entry_set_lists_finishes_per_number_and_rarity(): void
    {
        $set = $this->set();
        $this->card($set, '001', [['R', Finish::Foil], ['R', Finish::Normal], ['C', Finish::Normal]]);
        $rules = new ScriptedRules(static fn (): QuickEntryParse => new QuickEntryParse([], []));

        $this->handlerWith(new FakeGameModule(rules: $rules))(new ParseQuickEntry($set->id()->toString(), 'x'));

        self::assertNotNull($rules->seenSet);
        self::assertSame([Finish::Normal, Finish::Foil], $rules->seenSet->finishesOf('001', RarityCode::fromString('R')));
        self::assertSame([Finish::Normal], $rules->seenSet->finishesOf('001', RarityCode::fromString('C')));
        self::assertSame([], $rules->seenSet->finishesOf('002', RarityCode::fromString('C')));
    }

    public function test_a_line_without_printing_becomes_a_rejection_instead_of_a_crash(): void
    {
        $set = $this->set();
        $this->card($set, '001', [['R', Finish::Normal], ['C', Finish::Normal]]);
        $rules = new ScriptedRules(static fn (): QuickEntryParse => new QuickEntryParse([
            new QuickEntryLine('001', RarityCode::fromString('R'), 1, Finish::Etched, '001 etched'),
            new QuickEntryLine('001', RarityCode::fromString('SR'), 1),
            new QuickEntryLine('999', RarityCode::fromString('R'), 1),
            new QuickEntryLine('001', RarityCode::fromString('C'), 2),
        ], []));

        $result = $this->handlerWith(new FakeGameModule(rules: $rules))(new ParseQuickEntry($set->id()->toString(), 'x'));

        self::assertSame([
            ['token' => '001 etched', 'reason' => 'finish_not_in_card'],
            ['token' => '001', 'reason' => 'rarity_not_in_card'],
            ['token' => '999', 'reason' => 'unknown_number'],
        ], $result->rejected);
        self::assertCount(1, $result->lines);
        self::assertSame(2, $result->lines[0]['quantity']);
    }

    public function test_piece_limit_uses_the_separators_of_the_game(): void
    {
        $set = $this->set();
        $rules = new ScriptedRules(static fn (): QuickEntryParse => new QuickEntryParse([], []), '/;/u');
        $handler = $this->handlerWith(new FakeGameModule(rules: $rules));

        // 201 pieces separated by "+" are a single piece for this game.
        $handler(new ParseQuickEntry($set->id()->toString(), implode('+', array_fill(0, 201, '001'))));
        $this->addToAssertionCount(1);

        $this->expectException(QuickEntryTooLong::class);
        $handler(new ParseQuickEntry($set->id()->toString(), implode(';', array_fill(0, 201, '001'))));
    }

    public function test_parse_on_set_without_cards_rejects_every_token_unknown_number(): void
    {
        $set = $this->set();

        $result = ($this->handler)(new ParseQuickEntry($set->id()->toString(), '001+002 sr, 034*2'));

        self::assertSame([], $result->lines);
        self::assertSame([
            ['token' => '001', 'reason' => 'unknown_number'],
            ['token' => '002 sr', 'reason' => 'unknown_number'],
            ['token' => '034*2', 'reason' => 'unknown_number'],
        ], $result->rejected);
    }

    public function test_parse_unknown_set_throws_set_not_found(): void
    {
        foreach ([SetId::generate()->toString(), 'not-a-uuid'] as $id) {
            try {
                ($this->handler)(new ParseQuickEntry($id, '001'));
                self::fail('SetNotFound expected.');
            } catch (SetNotFound) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_parse_text_over_4000_characters_throws_quick_entry_too_long(): void
    {
        $set = $this->set();
        $this->card($set, '001', [['C', Finish::Normal]]);

        // 4000 characters are accepted, the 4001st is not (characters, not bytes).
        $accepted = ($this->handler)(new ParseQuickEntry($set->id()->toString(), '001'.str_repeat('é', 3997)));
        self::assertCount(1, [...$accepted->lines, ...$accepted->rejected]);

        $this->expectException(QuickEntryTooLong::class);
        ($this->handler)(new ParseQuickEntry($set->id()->toString(), '001'.str_repeat('é', 3998)));
    }

    public function test_parse_text_over_200_tokens_throws_quick_entry_too_long(): void
    {
        $set = $this->set();
        $this->card($set, '001', [['C', Finish::Normal]]);

        $accepted = ($this->handler)(new ParseQuickEntry($set->id()->toString(), implode('+', array_fill(0, 200, '001'))));
        self::assertCount(200, $accepted->lines);
        // Empty pieces do not count.
        $padded = ($this->handler)(new ParseQuickEntry($set->id()->toString(), implode(";\n, ", array_fill(0, 200, '001')).'+ + ,'));
        self::assertCount(200, $padded->lines);

        foreach (['+', "\n", ',', ';'] as $separator) {
            try {
                ($this->handler)(new ParseQuickEntry($set->id()->toString(), implode($separator, array_fill(0, 201, '001'))));
                self::fail('QuickEntryTooLong expected for '.$separator);
            } catch (QuickEntryTooLong) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_too_many_pieces_are_refused_before_the_set_is_looked_up(): void
    {
        $this->expectException(QuickEntryTooLong::class);

        ($this->handler)(new ParseQuickEntry(SetId::generate()->toString(), implode('+', array_fill(0, 201, '001'))));
    }

    public function test_too_long_text_is_refused_before_the_set_is_looked_up(): void
    {
        $this->expectException(QuickEntryTooLong::class);

        ($this->handler)(new ParseQuickEntry(SetId::generate()->toString(), str_repeat('a', 4001)));
    }
}

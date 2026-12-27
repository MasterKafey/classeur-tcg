<?php

declare(strict_types=1);

namespace App\Tests\Integration\Catalog;

use App\Catalog\Application\Port\PrintingImageRepository;
use App\Catalog\Application\Port\SetCoverReader;
use App\Catalog\Application\Query\SetCoverView;
use App\Catalog\Domain\Card;
use App\Catalog\Domain\CardId;
use App\Catalog\Domain\Finish;
use App\Catalog\Domain\GameCode;
use App\Catalog\Domain\LocalizedNames;
use App\Catalog\Domain\Port\CardRepository;
use App\Catalog\Domain\Port\RarityRepository;
use App\Catalog\Domain\Port\SetRepository;
use App\Catalog\Domain\Printing;
use App\Catalog\Domain\Rarity;
use App\Catalog\Domain\RarityCode;
use App\Catalog\Domain\Set;
use App\Catalog\Domain\SetId;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class DbalSetCoverReaderTest extends KernelTestCase
{
    public function test_owned_printings_come_first_then_rarer_then_lower_number(): void
    {
        $set = $this->readySet('CVR1');
        $common = $this->printing($set, '001', 'CVC');
        $super = $this->printing($set, '003', 'CVSR');
        // Created before 002 so that the printing id order contradicts the number order.
        $ultraLater = $this->printing($set, '004', 'CVUR');
        $ultra = $this->printing($set, '002', 'CVUR');

        $covers = $this->covers([$set], [$common]);

        self::assertSame([$common->id()->toString(), $ultra->id()->toString(), $ultraLater->id()->toString()], $this->ids($covers, $set));
        self::assertNotContains($super->id()->toString(), $this->ids($covers, $set));
        self::assertEquals(new SetCoverView($common->id()->toString(), '001', 'CVC', 'yugioh/CVR1/001.jpg'), $covers[$set->id()->toString()][0]);
    }

    public function test_printing_image_wins_over_card_image_and_printings_without_image_are_skipped(): void
    {
        $set = $this->readySet('CVR2');
        $own = $this->printing($set, '001', 'CVC', ownImage: 'yugioh/CVR2/001-own.jpg');
        $fromCard = $this->printing($set, '002', 'CVC');
        $bare = $this->printing($set, '003', 'CVUR', withCardImage: false);

        $covers = $this->covers([$set], [$bare]);

        self::assertSame([$own->id()->toString(), $fromCard->id()->toString()], $this->ids($covers, $set), 'the owned printing without any image is absent');
        $views = $covers[$set->id()->toString()];
        self::assertSame(['yugioh/CVR2/001-own.jpg', 'yugioh/CVR2/002.jpg'], [$views[0]->imageKey, $views[1]->imageKey]);
    }

    public function test_two_printings_of_one_card_may_both_appear(): void
    {
        $set = $this->readySet('CVR3');
        $card = $this->card($set, '001', true);
        $common = $card->addPrinting(RarityCode::fromString('CVC'), Finish::Normal);
        $ultra = $card->addPrinting(RarityCode::fromString('CVUR'), Finish::Normal);
        self::assertNotNull($common);
        self::assertNotNull($ultra);
        self::getContainer()->get(CardRepository::class)->save($card);

        $covers = $this->covers([$set], []);

        self::assertSame([$ultra->id()->toString(), $common->id()->toString()], $this->ids($covers, $set));
    }

    public function test_set_not_ready_has_no_cover(): void
    {
        $set = $this->readySet('CVR4', ready: false);
        $this->printing($set, '001', 'CVC');

        self::assertSame([], $this->covers([$set], []));
    }

    public function test_unknown_set_ids_are_ignored(): void
    {
        $set = $this->readySet('CVR5');
        $this->printing($set, '001', 'CVC');
        $reader = self::getContainer()->get(SetCoverReader::class);

        $covers = $reader->covers([SetId::generate()->toString(), $set->id()->toString()], []);

        self::assertSame([$set->id()->toString()], array_keys($covers));
        self::assertSame([], $reader->covers([], []));
    }

    public function test_owned_printings_of_another_set_do_not_change_the_order(): void
    {
        $set = $this->readySet('CVR6');
        $other = $this->readySet('CVR7');
        $this->printing($set, '001', 'CVC');
        $ultra = $this->printing($set, '002', 'CVUR');
        $foreign = $this->printing($other, '001', 'CVC');

        $covers = $this->covers([$set, $other], [$foreign]);

        self::assertSame($ultra->id()->toString(), $this->ids($covers, $set)[0], 'the rarer printing still leads');
        self::assertSame([$foreign->id()->toString()], $this->ids($covers, $other));
    }

    public function test_numbers_are_compared_as_text_in_byte_order(): void
    {
        $set = $this->readySet('CVR9');
        $nine = $this->printing($set, '9', 'CVC');
        $ten = $this->printing($set, '10', 'CVC');
        $lower = $this->printing($set, 'a1', 'CVC');

        $ids = $this->ids($this->covers([$set], []), $set);

        // Created 9, 10, a1: neither the id order nor a numeric or locale order gives this one ("a1" would come before "9" and "10" in a locale order).
        self::assertSame([$ten->id()->toString(), $nine->id()->toString(), $lower->id()->toString()], $ids);
    }

    public function test_same_card_same_rarity_in_two_finishes_is_ordered_by_printing_id(): void
    {
        $set = $this->readySet('CVRA');
        $card = $this->card($set, '001', true);
        $normal = $card->addPrinting(RarityCode::fromString('CVC'), Finish::Normal);
        $foil = $card->addPrinting(RarityCode::fromString('CVC'), Finish::Foil);
        self::assertNotNull($normal);
        self::assertNotNull($foil);
        self::getContainer()->get(CardRepository::class)->save($card);
        $expected = [$normal->id()->toString(), $foil->id()->toString()];
        sort($expected);

        self::assertSame($expected, $this->ids($this->covers([$set], []), $set));
    }

    public function test_unknown_rarity_counts_as_900(): void
    {
        $set = $this->readySet('CVR8');
        $this->printing($set, '001', 'CVUR');
        $unknown = $this->printing($set, '002', 'CVX');

        $ids = $this->ids($this->covers([$set], []), $set);

        self::assertSame($unknown->id()->toString(), $ids[0]);
    }

    private function readySet(string $code, bool $ready = true): Set
    {
        $game = GameCode::fromString('yugioh');
        $set = Set::list(SetId::generate(), $game, $code, 'Cover '.$code, new \DateTimeImmutable('2022-11-17'), 100, 'ref', new \DateTimeImmutable('2026-06-10 12:00:00+00:00'));
        $set->markSyncing(new \DateTimeImmutable('2026-06-10 12:01:00+00:00'));
        if ($ready) {
            $set->markReady(new \DateTimeImmutable('2026-06-10 12:02:00+00:00'));
        }
        self::getContainer()->get(SetRepository::class)->save($set);
        self::getContainer()->get(RarityRepository::class)->upsertAll($game, [
            new Rarity($game, RarityCode::fromString('CVC'), 'Common', 'C', 10, false, '/^$/', 'c', null),
            new Rarity($game, RarityCode::fromString('CVSR'), 'Super', 'SR', 30, false, '/^$/', 'sr', null),
            new Rarity($game, RarityCode::fromString('CVUR'), 'Ultra', 'UR', 40, false, '/^$/', 'ur', null),
        ]);

        return $set;
    }

    private function card(Set $set, string $number, bool $withImage): Card
    {
        $card = Card::create(CardId::generate(), $set->id(), $number, LocalizedNames::fromArray(['en' => 'Card '.$number]), [], 'x'.$number);
        if ($withImage) {
            $card->attachImage('yugioh/'.$set->code().'/'.$number.'.jpg');
        }

        return $card;
    }

    private function printing(Set $set, string $number, string $rarity, ?string $ownImage = null, bool $withCardImage = true): Printing
    {
        $card = $this->card($set, $number, $withCardImage);
        $printing = $card->addPrinting(RarityCode::fromString($rarity), Finish::Normal);
        self::assertNotNull($printing);
        self::getContainer()->get(CardRepository::class)->save($card);
        if (null !== $ownImage) {
            self::getContainer()->get(PrintingImageRepository::class)->attach($printing->id(), $ownImage);
        }

        return $printing;
    }

    /**
     * @param list<Set>      $sets
     * @param list<Printing> $owned
     *
     * @return array<string, list<SetCoverView>>
     */
    private function covers(array $sets, array $owned): array
    {
        return self::getContainer()->get(SetCoverReader::class)->covers(
            array_map(static fn (Set $set): string => $set->id()->toString(), $sets),
            array_map(static fn (Printing $printing): string => $printing->id()->toString(), $owned),
        );
    }

    /**
     * @param array<string, list<SetCoverView>> $covers
     *
     * @return list<string>
     */
    private function ids(array $covers, Set $set): array
    {
        return array_map(static fn (SetCoverView $view): string => $view->printingId, $covers[$set->id()->toString()] ?? []);
    }
}

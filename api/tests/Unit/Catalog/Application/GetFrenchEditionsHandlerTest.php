<?php

declare(strict_types=1);

namespace App\Tests\Unit\Catalog\Application;

use App\Catalog\Application\FrenchEditions;
use App\Catalog\Application\Query\GetFrenchEditions;
use App\Catalog\Application\Query\GetFrenchEditionsHandler;
use App\Catalog\Domain\Card;
use App\Catalog\Domain\CardId;
use App\Catalog\Domain\GameCode;
use App\Catalog\Domain\LocalizedNames;
use App\Catalog\Domain\RegionalCodes;
use App\Catalog\Domain\RegionalNumbering;
use App\Catalog\Domain\Set;
use App\Catalog\Domain\SetId;
use App\Tests\Catalog\InMemory\InMemoryCardRepository;
use App\Tests\Catalog\InMemory\InMemoryRegionalNumberingRepository;
use App\Tests\Catalog\InMemory\InMemorySetRepository;
use PHPUnit\Framework\TestCase;

final class GetFrenchEditionsHandlerTest extends TestCase
{
    private InMemorySetRepository $sets;
    private InMemoryCardRepository $cards;
    private InMemoryRegionalNumberingRepository $numberings;
    private GetFrenchEditionsHandler $handler;

    protected function setUp(): void
    {
        $this->sets = new InMemorySetRepository();
        $this->cards = new InMemoryCardRepository();
        $this->numberings = new InMemoryRegionalNumberingRepository();
        $this->handler = new GetFrenchEditionsHandler(new FrenchEditions($this->sets, $this->cards, $this->numberings));
    }

    /**
     * @param list<string> $numbers
     */
    private function seed(string $code, array $numbers, bool $merged = true): Set
    {
        $set = Set::list(SetId::generate(), GameCode::fromString('yugioh'), $code, $code, null, \count($numbers), $code, new \DateTimeImmutable('2026-01-01 00:00:00+00:00'));
        if ($merged) {
            $set->markSyncing(new \DateTimeImmutable('2026-01-01 00:00:00+00:00'));
            $set->markReady(new \DateTimeImmutable('2026-01-01 00:00:00+00:00'));
        }
        $this->sets->save($set);
        foreach ($numbers as $number) {
            $this->cards->save(Card::create(CardId::generate(), $set->id(), $number, LocalizedNames::fromArray(['en' => $code.' '.$number]), [], $number));
        }

        return $set;
    }

    /** @return array<string, string> card id => number */
    private function cardIds(Set $set): array
    {
        return $this->cards->numbersBySets([$set->id()])[$set->id()->toString()];
    }

    public function test_gives_the_french_number_of_each_card_of_the_french_edition(): void
    {
        $sdk = $this->seed('SDK', ['001', '002', '003', '013']);
        $sdk->changeRegionalCodes(RegionalCodes::fromArray(['fr' => 'DDK']));
        $this->sets->save($sdk);
        $this->numberings->save($sdk->id(), RegionalNumbering::fromArray(['DDK-F' => ['001' => '001', '002' => '003', '012' => '013', '099' => '099']]));
        $ids = array_flip($this->cardIds($sdk));

        $editions = ($this->handler)(new GetFrenchEditions([$sdk->id()->toString()]));

        self::assertSame([$sdk->id()->toString()], array_keys($editions));
        $edition = $editions[$sdk->id()->toString()];
        self::assertSame('DDK', $edition->code);
        self::assertSame(3, $edition->cardCount, 'a French number of a card the set does not have counts for nothing');
        $expected = [$ids['001'] => 'F001', $ids['003'] => 'F002', $ids['013'] => 'F012'];
        ksort($expected);
        $numbers = $edition->numbers;
        ksort($numbers);
        self::assertSame($expected, $numbers);
        self::assertFalse($edition->has($ids['002']), 'Hitotsu-Me Giant is not in DDK');
        self::assertTrue($edition->has($ids['013']));
    }

    public function test_a_set_without_french_numbering_or_not_merged_by_the_current_numbering_has_none(): void
    {
        $plain = $this->seed('MAMO', ['001']);
        $old = $this->seed('LOB', ['001'], merged: false);
        $this->numberings->save($old->id(), RegionalNumbering::fromArray(['LOB-F' => ['001' => '001']]));

        self::assertSame([], ($this->handler)(new GetFrenchEditions([$plain->id()->toString(), $old->id()->toString(), 'nope', SetId::generate()->toString()])));
        self::assertSame([], ($this->handler)(new GetFrenchEditions([])));
    }
}

<?php

declare(strict_types=1);

namespace App\Tests\Contract\Catalog;

use App\Catalog\Domain\Card;
use App\Catalog\Domain\CardId;
use App\Catalog\Domain\Finish;
use App\Catalog\Domain\GameCode;
use App\Catalog\Domain\LocalizedNames;
use App\Catalog\Domain\Port\CardRepository;
use App\Catalog\Domain\Printing;
use App\Catalog\Domain\PrintingId;
use App\Catalog\Domain\Rarity;
use App\Catalog\Domain\RarityCode;
use App\Catalog\Domain\Set;
use App\Catalog\Domain\SetId;

/**
 * Behaviour every CardRepository implementation must honour (in-memory and Doctrine alike).
 */
trait CardRepositoryContract
{
    abstract protected function cardRepository(): CardRepository;

    /** Stores a set where printingDetails() finds it. */
    abstract protected function seedSet(Set $set): void;

    /**
     * @param list<Rarity> $rarities
     */
    abstract protected function seedRarities(GameCode $game, array $rarities): void;

    /**
     * Forgets what the repository may hold in memory, so that the next read really goes to the storage.
     */
    protected function forgetLoadedCards(): void
    {
    }

    private function newCard(SetId $setId, string $number = '001', ?int $cardmarketId = null): Card
    {
        return Card::create(
            CardId::generate(),
            $setId,
            $number,
            LocalizedNames::fromArray(['en' => 'Dark Magician', 'fr' => 'Magicien Sombre']),
            ['family' => 'monster', 'tags' => ['spellcaster']],
            '46986414',
            $cardmarketId,
        );
    }

    /**
     * @param list<Printing> $printings
     *
     * @return list<string>
     */
    private function printingKeys(array $printings): array
    {
        $keys = array_map(static fn (Printing $printing): string => $printing->rarity()->toString().'/'.$printing->finish()->value, $printings);
        sort($keys);

        return $keys;
    }

    public function test_save_then_of_set_round_trips_every_field(): void
    {
        $repository = $this->cardRepository();
        $setId = SetId::generate();
        $card = $this->newCard($setId);
        $card->attachImage('yugioh/MAMO/001.jpg');
        $printing = $card->addPrinting(RarityCode::fromString('SR'), Finish::Normal);
        $repository->save($card);
        $this->forgetLoadedCards();

        $cards = $repository->ofSet($setId);

        self::assertCount(1, $cards);
        $loaded = $cards[0];
        self::assertTrue($card->id()->equals($loaded->id()));
        self::assertTrue($setId->equals($loaded->setId()));
        self::assertSame('001', $loaded->number());
        self::assertSame(['en' => 'Dark Magician', 'fr' => 'Magicien Sombre'], $loaded->names()->toArray());
        // JSONB does not keep the order of the keys.
        self::assertEquals(['family' => 'monster', 'tags' => ['spellcaster']], $loaded->attributes());
        self::assertSame('46986414', $loaded->sourceCardId());
        self::assertSame('yugioh/MAMO/001.jpg', $loaded->imageKey());
        self::assertCount(1, $loaded->printings());
        self::assertNotNull($printing);
        self::assertTrue($printing->id()->equals($loaded->printings()[0]->id()));
        self::assertTrue($card->id()->equals($loaded->printings()[0]->cardId()));
        self::assertSame(['SR/normal'], $this->printingKeys($loaded->printings()));
    }

    public function test_the_last_image_attempt_round_trips(): void
    {
        $repository = $this->cardRepository();
        $setId = SetId::generate();
        $card = $this->newCard($setId);
        $card->recordImageAttempt(new \DateTimeImmutable('2026-12-20 04:30:00+00:00'));
        $repository->save($card);
        $repository->save($this->newCard($setId, '002'));
        $this->forgetLoadedCards();

        $cards = $repository->ofSet($setId);

        self::assertEquals(new \DateTimeImmutable('2026-12-20 04:30:00+00:00'), $cards[0]->imageAttemptedAt());
        self::assertNull($cards[1]->imageAttemptedAt());
    }

    public function test_a_refreshed_source_card_id_is_persisted(): void
    {
        $repository = $this->cardRepository();
        $setId = SetId::generate();
        $repository->save($this->newCard($setId));
        $this->forgetLoadedCards();

        $card = $repository->ofSet($setId)[0];
        $card->refreshSourceCardId('fr/sv/sv10/001');
        $repository->save($card);
        $this->forgetLoadedCards();

        self::assertSame('fr/sv/sv10/001', $repository->ofSet($setId)[0]->sourceCardId());
    }

    public function test_the_cardmarket_id_round_trips_and_is_in_the_printing_details(): void
    {
        $repository = $this->cardRepository();
        $game = GameCode::fromString('yugioh');
        $set = Set::list(SetId::generate(), $game, 'CMK', 'Cardmarket Set', null, 2, 'ref', new \DateTimeImmutable('2026-01-01 00:00:00+00:00'));
        $this->seedSet($set);
        $this->seedRarities($game, [new Rarity($game, RarityCode::fromString('SR'), 'Super Rare', 'Super', 30, false, '^super$', 'super rare', 'super')]);
        $with = $this->newCard($set->id(), '001', 12345);
        $withPrinting = $with->addPrinting(RarityCode::fromString('SR'), Finish::Normal);
        $without = $this->newCard($set->id(), '002');
        $withoutPrinting = $without->addPrinting(RarityCode::fromString('SR'), Finish::Normal);
        $repository->save($with);
        $repository->save($without);
        $this->forgetLoadedCards();
        self::assertNotNull($withPrinting);
        self::assertNotNull($withoutPrinting);

        $loaded = $repository->ofSet($set->id());
        self::assertSame([12345, null], array_map(static fn (Card $card): ?int => $card->cardmarketId(), $loaded));

        $loaded[0]->refreshCardmarketId(999);
        $repository->save($loaded[0]);
        $this->forgetLoadedCards();
        self::assertSame(999, $repository->ofSet($set->id())[0]->cardmarketId());

        $details = $repository->printingDetails([$withPrinting->id(), $withoutPrinting->id()]);
        self::assertSame([999, null], array_map(static fn ($detail): ?int => $detail->cardmarketId, $details));
    }

    public function test_the_cardmarket_id_of_a_printing_round_trips_and_wins_over_the_card_one_in_the_details(): void
    {
        $repository = $this->cardRepository();
        $game = GameCode::fromString('yugioh');
        $set = Set::list(SetId::generate(), $game, 'PKB', 'Printing Cardmarket Set', null, 1, 'ref', new \DateTimeImmutable('2026-01-01 00:00:00+00:00'));
        $this->seedSet($set);
        $this->seedRarities($game, [new Rarity($game, RarityCode::fromString('SR'), 'Super Rare', 'Super', 30, false, '^super$', 'super rare', 'super')]);
        $card = $this->newCard($set->id(), '001', 805390);
        $normal = $card->addPrinting(RarityCode::fromString('SR'), Finish::Normal);
        $pokeball = $card->addPrinting(RarityCode::fromString('SR'), Finish::Pokeball, 806408);
        self::assertNotNull($normal);
        self::assertNotNull($pokeball);
        $repository->save($card);
        $this->forgetLoadedCards();

        $printings = $repository->ofSet($set->id())[0]->printings();
        $byFinish = [];
        foreach ($printings as $printing) {
            $byFinish[$printing->finish()->value] = $printing->cardmarketId();
        }
        ksort($byFinish);
        self::assertSame(['normal' => null, 'pokeball' => 806408], $byFinish);

        $details = $repository->printingDetails([$normal->id(), $pokeball->id()]);
        self::assertSame([805390, 806408], array_map(static fn ($detail): ?int => $detail->cardmarketId, $details));
        self::assertSame([Finish::Normal, Finish::Pokeball], array_map(static fn ($detail): Finish => $detail->finish, $details));

        // A known id follows a later save, a null one never erases it.
        $loaded = $repository->ofSet($set->id())[0];
        self::assertNull($loaded->addPrinting(RarityCode::fromString('SR'), Finish::Pokeball, 806999));
        self::assertNull($loaded->addPrinting(RarityCode::fromString('SR'), Finish::Normal));
        $repository->save($loaded);
        $this->forgetLoadedCards();
        $details = $repository->printingDetails([$normal->id(), $pokeball->id()]);
        self::assertSame([805390, 806999], array_map(static fn ($detail): ?int => $detail->cardmarketId, $details));
    }

    public function test_a_beta_printing_reads_back_with_its_finish(): void
    {
        $repository = $this->cardRepository();
        $game = GameCode::fromString('yugioh');
        $set = Set::list(SetId::generate(), $game, 'BET', 'Beta Set', null, 1, 'ref', new \DateTimeImmutable('2026-01-01 00:00:00+00:00'));
        $this->seedSet($set);
        $this->seedRarities($game, [new Rarity($game, RarityCode::fromString('R'), 'Rare', 'R', 30, false, '^rare$', 'rare', 'rare')]);
        $card = $this->newCard($set->id());
        $normal = $card->addPrinting(RarityCode::fromString('R'), Finish::Normal);
        $beta = $card->addPrinting(RarityCode::fromString('R'), Finish::Beta);
        self::assertNotNull($normal);
        self::assertNotNull($beta);
        $repository->save($card);
        $this->forgetLoadedCards();

        self::assertSame(['R/beta', 'R/normal'], $this->printingKeys($repository->ofSet($set->id())[0]->printings()));
        $details = $repository->printingDetails([$normal->id(), $beta->id()]);
        self::assertSame([Finish::Normal, Finish::Beta], array_map(static fn ($detail): Finish => $detail->finish, $details));
    }

    public function test_validated_names_round_trip(): void
    {
        $repository = $this->cardRepository();
        $setId = SetId::generate();
        $card = $this->newCard($setId);
        $repository->save($card);
        $this->forgetLoadedCards();

        self::assertSame([], $repository->ofSet($setId)[0]->validatedNames());

        $loaded = $repository->ofSet($setId)[0];
        self::assertTrue($loaded->validateName('fr', 'Magicien Noir'));
        $repository->save($loaded);
        $this->forgetLoadedCards();

        $reloaded = $repository->ofSet($setId)[0];
        self::assertSame(['fr' => 'Magicien Noir'], $reloaded->validatedNames());
        self::assertSame('Magicien Noir', $reloaded->names()->get('fr'));
    }

    public function test_find_returns_the_card_with_its_printings_or_null(): void
    {
        $repository = $this->cardRepository();
        $card = $this->newCard(SetId::generate());
        $card->addPrinting(RarityCode::fromString('SR'), Finish::Normal);
        $repository->save($card);
        $this->forgetLoadedCards();

        $found = $repository->find($card->id());

        self::assertNotNull($found);
        self::assertTrue($card->id()->equals($found->id()));
        self::assertSame(['SR/normal'], $this->printingKeys($found->printings()));
        self::assertNull($repository->find(CardId::generate()));
    }

    public function test_of_set_only_returns_the_cards_of_that_set(): void
    {
        $repository = $this->cardRepository();
        $setId = SetId::generate();
        $repository->save($this->newCard($setId, '002'));
        $repository->save($this->newCard($setId, '001'));
        $repository->save($this->newCard(SetId::generate()));
        $this->forgetLoadedCards();

        $numbers = array_map(static fn (Card $card): string => $card->number(), $repository->ofSet($setId));
        sort($numbers);

        self::assertSame(['001', '002'], $numbers);
        self::assertSame([], $repository->ofSet(SetId::generate()));
    }

    public function test_card_save_merges_printings_without_deleting(): void
    {
        $repository = $this->cardRepository();
        $setId = SetId::generate();
        $card = $this->newCard($setId);
        $card->addPrinting(RarityCode::fromString('SR'), Finish::Normal);
        $repository->save($card);
        $this->forgetLoadedCards();

        $loaded = $repository->ofSet($setId)[0];
        $loaded->addPrinting(RarityCode::fromString('UR'), Finish::Normal);
        $loaded->rename(LocalizedNames::fromArray(['en' => 'Dark Magician', 'fr' => 'Magicien des Ténèbres']));
        $loaded->changeAttributes(['family' => 'monster', 'tags' => ['spellcaster', 'normal']]);
        $repository->save($loaded);
        $repository->save($loaded);
        $this->forgetLoadedCards();

        $reloaded = $repository->ofSet($setId)[0];
        self::assertSame(['SR/normal', 'UR/normal'], $this->printingKeys($reloaded->printings()));
        self::assertSame('Magicien des Ténèbres', $reloaded->names()->get('fr'));
        self::assertSame(['spellcaster', 'normal'], $reloaded->attributes()['tags']);

        // Saving again after a later addition keeps the earlier printings.
        $reloaded->addPrinting(RarityCode::fromString('C'), Finish::Normal);
        $repository->save($reloaded);
        $this->forgetLoadedCards();

        self::assertSame(['C/normal', 'SR/normal', 'UR/normal'], $this->printingKeys($repository->ofSet($setId)[0]->printings()));
    }

    public function test_saving_a_new_card_with_an_existing_set_and_number_fails(): void
    {
        $repository = $this->cardRepository();
        $setId = SetId::generate();
        $repository->save($this->newCard($setId, '001'));

        $this->expectException(\Throwable::class);
        $repository->save($this->newCard($setId, '001'));
    }

    public function test_set_ids_with_missing_images_keeps_the_sets_with_a_card_without_image(): void
    {
        $repository = $this->cardRepository();
        $complete = SetId::generate();
        $partial = SetId::generate();
        $bare = SetId::generate();
        $empty = SetId::generate();

        $withImage = $this->newCard($complete, '001');
        $withImage->attachImage('yugioh/CMP/001.jpg');
        $repository->save($withImage);
        $partialWithImage = $this->newCard($partial, '001');
        $partialWithImage->attachImage('yugioh/PRT/001.jpg');
        $repository->save($partialWithImage);
        $repository->save($this->newCard($partial, '002'));
        $repository->save($this->newCard($partial, '003'));
        $repository->save($this->newCard($bare, '001'));
        $this->forgetLoadedCards();

        $found = $repository->setIdsWithMissingImages([$bare, $complete, $empty, $partial, $bare], new \DateTimeImmutable('2026-12-14 04:30:00+00:00'));

        self::assertSame(
            [$bare->toString(), $partial->toString()],
            array_map(static fn (SetId $id): string => $id->toString(), $found),
        );
        self::assertSame([], $repository->setIdsWithMissingImages([], new \DateTimeImmutable('2026-12-14 04:30:00+00:00')));
    }

    public function test_set_ids_with_missing_images_leaves_out_the_cards_attempted_since_the_given_date(): void
    {
        $repository = $this->cardRepository();
        $since = new \DateTimeImmutable('2026-12-14 04:30:00+00:00');
        $recentlyFailed = SetId::generate();
        $longAgoFailed = SetId::generate();
        $mixed = SetId::generate();

        $recent = $this->newCard($recentlyFailed);
        $recent->recordImageAttempt($since);
        $repository->save($recent);
        $old = $this->newCard($longAgoFailed);
        $old->recordImageAttempt(new \DateTimeImmutable('2026-12-14 04:29:59+00:00'));
        $repository->save($old);
        $mixedRecent = $this->newCard($mixed, '001');
        $mixedRecent->recordImageAttempt($since);
        $repository->save($mixedRecent);
        $repository->save($this->newCard($mixed, '002'));
        $this->forgetLoadedCards();

        $found = $repository->setIdsWithMissingImages([$recentlyFailed, $longAgoFailed, $mixed], $since);

        self::assertSame(
            [$longAgoFailed->toString(), $mixed->toString()],
            array_map(static fn (SetId $id): string => $id->toString(), $found),
        );
    }

    public function test_printing_details_single_query_ignores_unknown_ids(): void
    {
        $repository = $this->cardRepository();
        $game = GameCode::fromString('yugioh');
        $set = Set::list(SetId::generate(), $game, 'CTR', 'Contract Set', null, 2, 'ref', new \DateTimeImmutable('2026-01-01 00:00:00+00:00'));
        $this->seedSet($set);
        $this->seedRarities($game, [new Rarity($game, RarityCode::fromString('SR'), 'Super Rare', 'Super', 30, false, '^super$', 'super rare', 'super')]);
        $card = $this->newCard($set->id(), '001');
        $foil = $card->addPrinting(RarityCode::fromString('SR'), Finish::Foil);
        $odd = $card->addPrinting(RarityCode::fromString('X-odd'), Finish::Normal);
        $repository->save($card);
        $other = $this->newCard($set->id(), '002');
        $common = $other->addPrinting(RarityCode::fromString('SR'), Finish::Normal);
        $repository->save($other);
        $this->forgetLoadedCards();
        self::assertNotNull($foil);
        self::assertNotNull($odd);
        self::assertNotNull($common);

        $details = $repository->printingDetails([$common->id(), PrintingId::generate(), $odd->id(), $foil->id(), $common->id()]);

        self::assertSame(
            [$common->id()->toString(), $odd->id()->toString(), $foil->id()->toString()],
            array_map(static fn ($detail): string => $detail->printingId->toString(), $details),
        );
        $first = $details[0];
        self::assertTrue($other->id()->equals($first->cardId));
        self::assertTrue($set->id()->equals($first->setId));
        self::assertSame('yugioh', $first->game->toString());
        self::assertSame('CTR', $first->setCode);
        self::assertSame('Contract Set', $first->setName);
        self::assertSame('002', $first->number);
        self::assertSame(['en' => 'Dark Magician', 'fr' => 'Magicien Sombre'], $first->cardNames->toArray());
        self::assertSame('SR', $first->rarityCode->toString());
        self::assertSame('Super Rare', $first->rarityLabel);
        self::assertSame('Super', $first->rarityShortLabel);
        self::assertSame(30, $first->raritySortOrder);
        self::assertSame(Finish::Normal, $first->finish);
        // A rarity the game does not list: its code stands for both labels.
        self::assertSame(['X-odd', 'X-odd'], [$details[1]->rarityLabel, $details[1]->rarityShortLabel]);
        self::assertSame(900, $details[1]->raritySortOrder);
        self::assertSame(Finish::Foil, $details[2]->finish);
        self::assertSame([], $repository->printingDetails([]));
        self::assertSame([], $repository->printingDetails([PrintingId::generate()]));
    }

    public function test_count_by_sets_counts_cards_and_leaves_out_empty_sets(): void
    {
        $repository = $this->cardRepository();
        $three = SetId::generate();
        $one = SetId::generate();
        $empty = SetId::generate();
        foreach (['001', '002', '003'] as $number) {
            $repository->save($this->newCard($three, $number));
        }
        $repository->save($this->newCard($one));
        $repository->save($this->newCard(SetId::generate()));
        $this->forgetLoadedCards();

        $counts = $repository->countBySets([$three, $empty, $one, $three]);

        // The order of the keys is not part of the contract.
        $expected = [$three->toString() => 3, $one->toString() => 1];
        ksort($expected);
        ksort($counts);
        self::assertSame($expected, $counts);
        self::assertSame([], $repository->countBySets([]));
    }

    public function test_numbers_by_sets_gives_the_number_of_each_card_by_set(): void
    {
        $repository = $this->cardRepository();
        $sdk = SetId::generate();
        $other = SetId::generate();
        $terra = $this->newCard($sdk, '013');
        $giant = $this->newCard($sdk, '002');
        $repository->save($terra);
        $repository->save($giant);
        $repository->save($this->newCard($other, '100'));
        $this->forgetLoadedCards();

        $numbers = $repository->numbersBySets([$sdk, SetId::generate()]);

        self::assertSame([$sdk->toString()], array_keys($numbers), 'a set without cards is absent');
        $expected = [$giant->id()->toString() => '002', $terra->id()->toString() => '013'];
        ksort($expected);
        $actual = $numbers[$sdk->toString()];
        ksort($actual);
        self::assertSame($expected, $actual);
        self::assertSame([], $repository->numbersBySets([]));
    }
}

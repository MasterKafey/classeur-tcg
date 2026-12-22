<?php

declare(strict_types=1);

namespace App\Tests\Contract\Catalog;

use App\Catalog\Domain\Card;
use App\Catalog\Domain\CardId;
use App\Catalog\Domain\Finish;
use App\Catalog\Domain\LocalizedNames;
use App\Catalog\Domain\Port\CardRepository;
use App\Catalog\Domain\Printing;
use App\Catalog\Domain\RarityCode;
use App\Catalog\Domain\SetId;

/**
 * Behaviour every CardRepository implementation must honour (in-memory and Doctrine alike).
 */
trait CardRepositoryContract
{
    abstract protected function cardRepository(): CardRepository;

    /**
     * Forgets what the repository may hold in memory, so that the next read really goes to the storage.
     */
    protected function forgetLoadedCards(): void
    {
    }

    private function newCard(SetId $setId, string $number = '001'): Card
    {
        return Card::create(
            CardId::generate(),
            $setId,
            $number,
            LocalizedNames::fromArray(['en' => 'Dark Magician', 'fr' => 'Magicien Sombre']),
            ['family' => 'monster', 'tags' => ['spellcaster']],
            '46986414',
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

        $found = $repository->setIdsWithMissingImages([$bare, $complete, $empty, $partial, $bare]);

        self::assertSame(
            [$bare->toString(), $partial->toString()],
            array_map(static fn (SetId $id): string => $id->toString(), $found),
        );
        self::assertSame([], $repository->setIdsWithMissingImages([]));
    }
}

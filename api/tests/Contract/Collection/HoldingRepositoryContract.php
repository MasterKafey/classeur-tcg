<?php

declare(strict_types=1);

namespace App\Tests\Contract\Collection;

use App\Collection\Domain\Holding;
use App\Collection\Domain\HoldingId;
use App\Collection\Domain\Language;
use App\Collection\Domain\Port\HoldingRepository;
use App\Collection\Domain\SetProgress;

/**
 * Behaviour every HoldingRepository implementation must honour (in-memory and Doctrine alike).
 */
trait HoldingRepositoryContract
{
    private const HOLDING_USER_A = '0199aaaa-bbbb-7ccc-8ddd-eeeeffff0001';
    private const HOLDING_USER_B = '0199aaaa-bbbb-7ccc-8ddd-eeeeffff0002';
    private const HOLDING_SET_1 = '0199aaaa-bbbb-7ccc-8ddd-000000000001';
    private const HOLDING_SET_2 = '0199aaaa-bbbb-7ccc-8ddd-000000000002';
    private const HOLDING_SET_3 = '0199aaaa-bbbb-7ccc-8ddd-000000000003';
    private const CARD_1 = '0199aaaa-bbbb-7ccc-8ddd-0000000000c1';
    private const CARD_2 = '0199aaaa-bbbb-7ccc-8ddd-0000000000c2';
    private const CARD_3 = '0199aaaa-bbbb-7ccc-8ddd-0000000000c3';
    private const CARD_4 = '0199aaaa-bbbb-7ccc-8ddd-0000000000c4';
    private const PRINTING_1 = '0199aaaa-bbbb-7ccc-8ddd-0000000000a1';
    private const PRINTING_2 = '0199aaaa-bbbb-7ccc-8ddd-0000000000a2';
    private const PRINTING_3 = '0199aaaa-bbbb-7ccc-8ddd-0000000000a3';
    private const PRINTING_4 = '0199aaaa-bbbb-7ccc-8ddd-0000000000a4';
    private const PRINTING_5 = '0199aaaa-bbbb-7ccc-8ddd-0000000000a5';

    abstract protected function holdings(): HoldingRepository;

    public function test_save_then_for_update_returns_the_holdings_keyed_by_printing_and_language(): void
    {
        $repository = $this->holdings();
        $french = $this->holding(self::HOLDING_USER_A, self::PRINTING_1, Language::French, self::CARD_1, self::HOLDING_SET_1, 2);
        $english = $this->holding(self::HOLDING_USER_A, self::PRINTING_1, Language::English, self::CARD_1, self::HOLDING_SET_1, 1);
        $repository->save($french, $english);
        $repository->save($this->holding(self::HOLDING_USER_B, self::PRINTING_2, Language::French, self::CARD_2, self::HOLDING_SET_1, 4));

        $found = $repository->forUpdate(self::HOLDING_USER_A, [
            [self::PRINTING_1, Language::French],
            [self::PRINTING_1, Language::English],
            [self::PRINTING_1, Language::German],
            [self::PRINTING_2, Language::French],
        ]);

        self::assertSame([self::PRINTING_1.'|en', self::PRINTING_1.'|fr'], $this->sortedKeys($found));
        $loaded = $found[self::PRINTING_1.'|fr'];
        self::assertTrue($loaded->id()->equals($french->id()));
        self::assertSame(self::HOLDING_USER_A, $loaded->userId());
        self::assertSame(self::PRINTING_1, $loaded->printingId());
        self::assertSame(Language::French, $loaded->language());
        self::assertSame(self::CARD_1, $loaded->cardId());
        self::assertSame(self::HOLDING_SET_1, $loaded->setId());
        self::assertSame(2, $loaded->quantity());
        self::assertSame($french->updatedAt()->getTimestamp(), $loaded->updatedAt()->getTimestamp());
        self::assertSame([], $repository->forUpdate(self::HOLDING_USER_A, []));
    }

    public function test_save_updates_the_quantity_of_an_existing_holding(): void
    {
        $repository = $this->holdings();
        $holding = $this->holding(self::HOLDING_USER_A, self::PRINTING_1, Language::French, self::CARD_1, self::HOLDING_SET_1, 2);
        $repository->save($holding);

        $loaded = $repository->forUpdate(self::HOLDING_USER_A, [[self::PRINTING_1, Language::French]])[self::PRINTING_1.'|fr'];
        $at = new \DateTimeImmutable('2026-12-24 18:30:00+00:00');
        $loaded->apply(-5, $at);
        $repository->save($loaded);

        $reloaded = $repository->forUpdate(self::HOLDING_USER_A, [[self::PRINTING_1, Language::French]])[self::PRINTING_1.'|fr'];
        self::assertSame(0, $reloaded->quantity());
        self::assertSame($at->getTimestamp(), $reloaded->updatedAt()->getTimestamp());
        self::assertTrue($reloaded->id()->equals($holding->id()));
    }

    public function test_holding_unique_per_user_printing_language(): void
    {
        $repository = $this->holdings();
        $repository->save(
            $this->holding(self::HOLDING_USER_A, self::PRINTING_1, Language::French, self::CARD_1, self::HOLDING_SET_1, 2),
            $this->holding(self::HOLDING_USER_A, self::PRINTING_1, Language::English, self::CARD_1, self::HOLDING_SET_1, 1),
            $this->holding(self::HOLDING_USER_B, self::PRINTING_1, Language::French, self::CARD_1, self::HOLDING_SET_1, 1),
        );

        $this->expectException(\LogicException::class);

        $repository->save($this->holding(self::HOLDING_USER_A, self::PRINTING_1, Language::French, self::CARD_1, self::HOLDING_SET_1, 7));
    }

    public function test_of_set_returns_only_positive_quantities_of_that_user(): void
    {
        $repository = $this->holdings();
        $repository->save(
            $this->holding(self::HOLDING_USER_A, self::PRINTING_2, Language::French, self::CARD_2, self::HOLDING_SET_1, 3),
            $this->holding(self::HOLDING_USER_A, self::PRINTING_1, Language::French, self::CARD_1, self::HOLDING_SET_1, 1),
            $this->holding(self::HOLDING_USER_A, self::PRINTING_1, Language::English, self::CARD_1, self::HOLDING_SET_1, 2),
            $this->holding(self::HOLDING_USER_A, self::PRINTING_3, Language::French, self::CARD_3, self::HOLDING_SET_1, 0),
            $this->holding(self::HOLDING_USER_A, self::PRINTING_4, Language::French, self::CARD_4, self::HOLDING_SET_2, 5),
            $this->holding(self::HOLDING_USER_B, self::PRINTING_1, Language::French, self::CARD_1, self::HOLDING_SET_1, 9),
        );

        $holdings = $repository->ofSet(self::HOLDING_USER_A, self::HOLDING_SET_1);

        self::assertSame(
            [self::PRINTING_1.'|en|2', self::PRINTING_1.'|fr|1', self::PRINTING_2.'|fr|3'],
            array_map(static fn (Holding $holding): string => $holding->key().'|'.$holding->quantity(), $holdings),
        );
        self::assertSame([], $repository->ofSet(self::HOLDING_USER_B, self::HOLDING_SET_2));
    }

    public function test_all_of_returns_positive_quantities_of_that_user_across_sets(): void
    {
        $repository = $this->holdings();
        $repository->save(
            $this->holding(self::HOLDING_USER_A, self::PRINTING_4, Language::French, self::CARD_4, self::HOLDING_SET_2, 5),
            $this->holding(self::HOLDING_USER_A, self::PRINTING_1, Language::French, self::CARD_1, self::HOLDING_SET_1, 1),
            $this->holding(self::HOLDING_USER_A, self::PRINTING_1, Language::English, self::CARD_1, self::HOLDING_SET_1, 2),
            $this->holding(self::HOLDING_USER_A, self::PRINTING_3, Language::French, self::CARD_3, self::HOLDING_SET_1, 0),
            $this->holding(self::HOLDING_USER_B, self::PRINTING_2, Language::French, self::CARD_2, self::HOLDING_SET_1, 9),
        );

        self::assertSame(
            [self::PRINTING_1.'|en|2', self::PRINTING_1.'|fr|1', self::PRINTING_4.'|fr|5'],
            array_map(static fn (Holding $holding): string => $holding->key().'|'.$holding->quantity(), $repository->allOf(self::HOLDING_USER_A)),
        );
        self::assertSame(self::HOLDING_SET_2, $repository->allOf(strtoupper(self::HOLDING_USER_A))[2]->setId());
        self::assertSame([], $repository->allOf('0199aaaa-bbbb-7ccc-8ddd-eeeeffff0009'));
    }

    public function test_progress_counts_distinct_cards_copies_and_duplicates_across_languages(): void
    {
        $repository = $this->holdings();
        $repository->save(
            // Card 1: two printings, two languages, 4 copies -> 3 duplicates.
            $this->holding(self::HOLDING_USER_A, self::PRINTING_1, Language::French, self::CARD_1, self::HOLDING_SET_1, 2),
            $this->holding(self::HOLDING_USER_A, self::PRINTING_1, Language::English, self::CARD_1, self::HOLDING_SET_1, 1),
            $this->holding(self::HOLDING_USER_A, self::PRINTING_2, Language::French, self::CARD_1, self::HOLDING_SET_1, 1),
            // Card 2: held at 0 -> not owned.
            $this->holding(self::HOLDING_USER_A, self::PRINTING_3, Language::French, self::CARD_2, self::HOLDING_SET_1, 0),
            // Card 3: one copy -> owned, no duplicate.
            $this->holding(self::HOLDING_USER_A, self::PRINTING_4, Language::English, self::CARD_3, self::HOLDING_SET_1, 1),
            // Another set that is not asked for.
            $this->holding(self::HOLDING_USER_A, self::PRINTING_5, Language::French, self::CARD_4, self::HOLDING_SET_3, 6),
            // Another user.
            $this->holding(self::HOLDING_USER_B, self::PRINTING_1, Language::French, self::CARD_1, self::HOLDING_SET_1, 5),
        );

        $progress = $repository->progress(self::HOLDING_USER_A, [self::HOLDING_SET_1, self::HOLDING_SET_2]);

        self::assertEquals([
            self::HOLDING_SET_1 => new SetProgress(self::HOLDING_SET_1, 2, 5, 3),
            self::HOLDING_SET_2 => new SetProgress(self::HOLDING_SET_2, 0, 0, 0),
        ], $progress);
        self::assertSame([], $repository->progress(self::HOLDING_USER_A, []));
    }

    public function test_owned_card_ids_lists_the_cards_held_in_at_least_one_copy_by_set(): void
    {
        $repository = $this->holdings();
        $repository->save(
            $this->holding(self::HOLDING_USER_A, self::PRINTING_1, Language::French, self::CARD_1, self::HOLDING_SET_1, 2),
            $this->holding(self::HOLDING_USER_A, self::PRINTING_2, Language::English, self::CARD_1, self::HOLDING_SET_1, 1),
            $this->holding(self::HOLDING_USER_A, self::PRINTING_3, Language::French, self::CARD_2, self::HOLDING_SET_1, 0),
            $this->holding(self::HOLDING_USER_A, self::PRINTING_4, Language::English, self::CARD_3, self::HOLDING_SET_1, 1),
            $this->holding(self::HOLDING_USER_A, self::PRINTING_5, Language::French, self::CARD_4, self::HOLDING_SET_3, 6),
            $this->holding(self::HOLDING_USER_B, self::PRINTING_3, Language::French, self::CARD_2, self::HOLDING_SET_1, 5),
        );

        $owned = $repository->ownedCardIds(self::HOLDING_USER_A, [strtoupper(self::HOLDING_SET_1), self::HOLDING_SET_2]);

        self::assertSame([self::HOLDING_SET_1], array_keys($owned), 'by lower-case set id, a set without any card held is absent');
        $cards = $owned[self::HOLDING_SET_1];
        sort($cards);
        $expected = [self::CARD_1, self::CARD_3];
        sort($expected);
        self::assertSame($expected, $cards);
        self::assertSame([], $repository->ownedCardIds(self::HOLDING_USER_A, []));
    }

    public function test_quantities_by_printing_sum_the_languages_and_keep_positive_quantities_of_that_user(): void
    {
        $repository = $this->holdings();
        $repository->save(
            $this->holding(self::HOLDING_USER_A, self::PRINTING_1, Language::French, self::CARD_1, self::HOLDING_SET_1, 3),
            $this->holding(self::HOLDING_USER_A, self::PRINTING_1, Language::English, self::CARD_1, self::HOLDING_SET_1, 2),
            $this->holding(self::HOLDING_USER_A, self::PRINTING_2, Language::French, self::CARD_2, self::HOLDING_SET_1, 0),
            $this->holding(self::HOLDING_USER_A, self::PRINTING_4, Language::French, self::CARD_4, self::HOLDING_SET_2, 5),
            $this->holding(self::HOLDING_USER_B, self::PRINTING_3, Language::French, self::CARD_3, self::HOLDING_SET_1, 9),
        );

        $all = $repository->quantitiesByPrinting(strtoupper(self::HOLDING_USER_A), null);
        $ofSet = $repository->quantitiesByPrinting(self::HOLDING_USER_A, strtoupper(self::HOLDING_SET_2));

        self::assertEquals([
            self::PRINTING_1 => ['setId' => self::HOLDING_SET_1, 'quantity' => 5],
            self::PRINTING_4 => ['setId' => self::HOLDING_SET_2, 'quantity' => 5],
        ], $all);
        self::assertEquals([self::PRINTING_4 => ['setId' => self::HOLDING_SET_2, 'quantity' => 5]], $ofSet);
        self::assertSame([], $repository->quantitiesByPrinting('0199aaaa-bbbb-7ccc-8ddd-eeeeffff0009', null));
    }

    public function test_delete_all_of_user_keeps_other_users(): void
    {
        $repository = $this->holdings();
        $repository->save(
            $this->holding(self::HOLDING_USER_A, self::PRINTING_1, Language::French, self::CARD_1, self::HOLDING_SET_1, 2),
            $this->holding(self::HOLDING_USER_A, self::PRINTING_4, Language::French, self::CARD_4, self::HOLDING_SET_2, 1),
            $this->holding(self::HOLDING_USER_B, self::PRINTING_1, Language::French, self::CARD_1, self::HOLDING_SET_1, 3),
        );

        $repository->deleteAllOf(self::HOLDING_USER_A);
        $repository->deleteAllOf(self::HOLDING_USER_A);

        self::assertSame([], $repository->ofSet(self::HOLDING_USER_A, self::HOLDING_SET_1));
        self::assertSame([], $repository->ofSet(self::HOLDING_USER_A, self::HOLDING_SET_2));
        self::assertSame([], $repository->forUpdate(self::HOLDING_USER_A, [[self::PRINTING_1, Language::French]]));
        self::assertCount(1, $repository->ofSet(self::HOLDING_USER_B, self::HOLDING_SET_1));
    }

    private function holding(string $userId, string $printingId, Language $language, string $cardId, string $setId, int $quantity): Holding
    {
        return new Holding(HoldingId::generate(), $userId, $printingId, $language, $cardId, $setId, $quantity, new \DateTimeImmutable('2026-12-20 10:00:00+00:00'));
    }

    /**
     * @param array<string, Holding> $holdings
     *
     * @return list<string>
     */
    private function sortedKeys(array $holdings): array
    {
        foreach ($holdings as $key => $holding) {
            self::assertSame($holding->key(), $key);
        }
        $keys = array_keys($holdings);
        sort($keys);

        return $keys;
    }
}

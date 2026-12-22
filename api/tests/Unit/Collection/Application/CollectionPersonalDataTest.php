<?php

declare(strict_types=1);

namespace App\Tests\Unit\Collection\Application;

use App\Catalog\Application\Query\GetPrintings;
use App\Catalog\Application\Query\SetSummary;
use App\Collection\Application\PersonalData\CollectionPersonalData;
use App\Collection\Domain\Batch;
use App\Collection\Domain\BatchKind;
use App\Collection\Domain\FollowedSet;
use App\Collection\Domain\Holding;
use App\Collection\Domain\Language;
use App\Tests\Collection\CollectionCatalogFixture as Catalog;
use App\Tests\Collection\InMemory\InMemoryBatchRepository;
use App\Tests\Collection\InMemory\InMemoryFollowedSetRepository;
use App\Tests\Collection\InMemory\InMemoryHoldingRepository;
use App\Tests\Collection\StubCatalogQueryBus;
use PHPUnit\Framework\TestCase;

final class CollectionPersonalDataTest extends TestCase
{
    private const ALICE = '0190a000-0000-7000-8000-000000000001';
    private const BOB = '0190a000-0000-7000-8000-000000000002';

    private InMemoryFollowedSetRepository $followed;
    private InMemoryHoldingRepository $holdings;
    private InMemoryBatchRepository $batches;
    private StubCatalogQueryBus $catalog;
    private CollectionPersonalData $contributor;

    protected function setUp(): void
    {
        $this->followed = new InMemoryFollowedSetRepository();
        $this->holdings = new InMemoryHoldingRepository();
        $this->batches = new InMemoryBatchRepository();
        $this->catalog = Catalog::catalog();
        $this->contributor = new CollectionPersonalData($this->followed, $this->holdings, $this->batches, $this->catalog);
    }

    public function test_export_contains_followed_sets_only_for_the_user(): void
    {
        $this->followed->add(new FollowedSet(self::ALICE, 'a', new \DateTimeImmutable()));
        $this->followed->add(new FollowedSet(self::BOB, 'b', new \DateTimeImmutable()));
        $this->catalog->addSummary(new SetSummary('a', 'yugioh', 'MAMO', 'Mystic Armory', null, 10, 'ready'));
        $this->catalog->addSummary(new SetSummary('b', 'yugioh', 'OTHR', 'Other', null, 10, 'ready'));

        self::assertSame('collection', $this->contributor->key());
        self::assertSame(
            ['followedSets' => [['game' => 'yugioh', 'code' => 'MAMO', 'name' => 'Mystic Armory']], 'holdings' => [], 'movements' => []],
            $this->contributor->export(self::ALICE),
        );
        self::assertSame(['followedSets' => [], 'holdings' => [], 'movements' => []], $this->contributor->export('0190a000-0000-7000-8000-000000000003'));
    }

    public function test_followed_sets_are_exported_by_name_then_code_like_the_list(): void
    {
        foreach (['z', 'b', 'a', 'c'] as $id) {
            $this->followed->add(new FollowedSet(self::ALICE, $id, new \DateTimeImmutable()));
        }
        $this->catalog->addSummary(new SetSummary('z', 'yugioh', 'ZZZ', 'alpha', null, 10, 'ready'));
        $this->catalog->addSummary(new SetSummary('b', 'yugioh', 'BBB', 'Beta', null, 10, 'ready'));
        $this->catalog->addSummary(new SetSummary('a', 'yugioh', 'AAA', 'Alpha', null, 10, 'ready'));
        $this->catalog->addSummary(new SetSummary('c', 'yugioh', 'CCC', 'beta', null, 10, 'ready'));

        self::assertSame(
            [
                ['game' => 'yugioh', 'code' => 'AAA', 'name' => 'Alpha'],
                ['game' => 'yugioh', 'code' => 'ZZZ', 'name' => 'alpha'],
                ['game' => 'yugioh', 'code' => 'BBB', 'name' => 'Beta'],
                ['game' => 'yugioh', 'code' => 'CCC', 'name' => 'beta'],
            ],
            $this->contributor->export(self::ALICE)['followedSets'],
        );
    }

    public function test_export_lists_positive_holdings_and_movements_sorted(): void
    {
        // No movement for this printing (held before the history began): it appears in the holdings only.
        $this->hold(self::ALICE, Catalog::P2_C, Language::French, Catalog::CARD_2, Catalog::SET, 2);
        // Its only copy was removed: the printing appears in the movements only.
        $this->hold(self::ALICE, Catalog::P1_SR, Language::French, Catalog::CARD_1, Catalog::SET, 0);
        $this->hold(self::ALICE, Catalog::P1_C, Language::French, Catalog::CARD_1, Catalog::SET, 0);
        $this->hold(self::ALICE, Catalog::P1_C, Language::English, Catalog::CARD_1, Catalog::SET, 3);
        // German copies held at 0: no holding exported, but the German movement is.
        $this->hold(self::ALICE, Catalog::OTHER_P1_UR, Language::German, Catalog::OTHER_CARD, Catalog::OTHER_SET, 0);
        // Stored last (printing identifier), exported first (set code).
        $this->hold(self::ALICE, Catalog::OTHER_P1_UR, Language::English, Catalog::OTHER_CARD, Catalog::OTHER_SET, 4);
        $this->hold(self::BOB, Catalog::P1_C, Language::French, Catalog::CARD_1, Catalog::SET, 9);

        $quickEntry = Batch::open(self::ALICE, BatchKind::QuickEntry, Catalog::SET, null, new \DateTimeImmutable('2026-12-20 10:00:00+00:00'));
        $quickEntry->record(Catalog::P1_C, Language::English, 3, 3);
        $adjustment = Batch::open(self::ALICE, BatchKind::Adjustment, Catalog::OTHER_SET, null, new \DateTimeImmutable('2026-12-20 10:05:00+00:00'));
        $adjustment->record(Catalog::OTHER_P1_UR, Language::German, 1, 1);
        $removal = Batch::open(self::ALICE, BatchKind::Adjustment, Catalog::SET, null, new \DateTimeImmutable('2026-12-20 10:10:00+00:00'));
        $removal->record(Catalog::P1_C, Language::French, -2, 0);
        $removal->record(Catalog::P1_SR, Language::French, -1, -1);
        $bobs = Batch::open(self::BOB, BatchKind::Adjustment, Catalog::SET, null, new \DateTimeImmutable('2026-12-20 09:00:00+00:00'));
        $bobs->record(Catalog::P1_C, Language::French, 9, 9);
        // Stored newest first: the export does not depend on the storage order.
        foreach ([$removal, $bobs, $adjustment, $quickEntry] as $batch) {
            $this->batches->add($batch);
        }

        $export = $this->contributor->export(self::ALICE);

        self::assertSame([
            ['game' => 'yugioh', 'setCode' => 'AAAA', 'number' => '001', 'rarity' => 'UR', 'finish' => 'foil', 'language' => 'en', 'quantity' => 4],
            ['game' => 'yugioh', 'setCode' => 'MAMO', 'number' => '001', 'rarity' => 'C', 'finish' => 'normal', 'language' => 'en', 'quantity' => 3],
            ['game' => 'yugioh', 'setCode' => 'MAMO', 'number' => '002', 'rarity' => 'C', 'finish' => 'normal', 'language' => 'fr', 'quantity' => 2],
        ], $export['holdings']);

        $movement = static fn (Batch $batch, string $setCode, string $number, string $rarity, string $language, int $requested, int $applied): array => [
            'batchId' => $batch->id()->toString(),
            'kind' => $batch->kind()->value,
            'at' => $batch->createdAt()->format(\DATE_ATOM),
            'setCode' => $setCode,
            'number' => $number,
            'rarity' => $rarity,
            'language' => $language,
            'requestedDelta' => $requested,
            'appliedDelta' => $applied,
        ];
        self::assertSame([
            $movement($adjustment, 'AAAA', '001', 'UR', 'de', 1, 1),
            // Within one card, in the order they happened.
            $movement($quickEntry, 'MAMO', '001', 'C', 'en', 3, 3),
            $movement($removal, 'MAMO', '001', 'C', 'fr', -2, 0),
            $movement($removal, 'MAMO', '001', 'SR', 'fr', -1, -1),
        ], $export['movements']);
        self::assertSame('2026-12-20T10:00:00+00:00', $export['movements'][1]['at']);
    }

    private function hold(string $userId, string $printingId, Language $language, string $cardId, string $setId, int $quantity): void
    {
        $holding = Holding::open($userId, $printingId, $language, $cardId, $setId, new \DateTimeImmutable());
        if ($quantity > 0) {
            $holding->apply($quantity, new \DateTimeImmutable());
        }
        $this->holdings->save($holding);
    }

    public function test_export_lists_import_movements_with_their_kind(): void
    {
        $this->hold(self::ALICE, Catalog::P2_C, Language::French, Catalog::CARD_2, Catalog::SET, 3);
        $import = Batch::open(self::ALICE, BatchKind::Import, null, null, new \DateTimeImmutable('2026-12-20 10:00:00+00:00'));
        $import->record(Catalog::P2_C, Language::French, 3, 3);
        $this->batches->add($import);

        $movements = $this->contributor->export(self::ALICE)['movements'];

        self::assertSame([[
            'batchId' => $import->id()->toString(),
            'kind' => 'import',
            'at' => '2026-12-20T10:00:00+00:00',
            'setCode' => 'MAMO',
            'number' => '002',
            'rarity' => 'C',
            'language' => 'fr',
            'requestedDelta' => 3,
            'appliedDelta' => 3,
        ]], $movements);
    }

    public function test_export_asks_catalog_each_printing_once(): void
    {
        $this->hold(self::ALICE, Catalog::P1_C, Language::French, Catalog::CARD_1, Catalog::SET, 2);
        $this->hold(self::ALICE, Catalog::P1_C, Language::English, Catalog::CARD_1, Catalog::SET, 1);
        $batch = Batch::open(self::ALICE, BatchKind::QuickEntry, Catalog::SET, null, new \DateTimeImmutable('2026-12-20 10:00:00+00:00'));
        $batch->record(Catalog::P1_C, Language::French, 2, 2);
        $batch->record(Catalog::P1_C, Language::English, 1, 1);
        $batch->record(Catalog::P2_C, Language::French, 1, 1);
        $this->batches->add($batch);

        $this->contributor->export(self::ALICE);

        $asked = array_values(array_filter($this->catalog->asked, static fn (object $query): bool => $query instanceof GetPrintings));
        self::assertCount(1, $asked);
        self::assertSame([Catalog::P1_C, Catalog::P2_C], $asked[0]->printingIds);
    }

    public function test_export_fails_when_catalog_does_not_describe_a_printing(): void
    {
        $unknown = '0190d000-0000-7000-8000-000000000099';
        $this->hold(self::ALICE, $unknown, Language::French, Catalog::CARD_1, Catalog::SET, 2);

        $this->expectException(\LogicException::class);

        $this->contributor->export(self::ALICE);
    }

    public function test_export_fails_when_catalog_does_not_describe_a_moved_printing(): void
    {
        $batch = Batch::open(self::ALICE, BatchKind::Adjustment, Catalog::SET, null, new \DateTimeImmutable());
        $batch->record('0190d000-0000-7000-8000-000000000099', Language::French, -1, 0);
        $this->batches->add($batch);

        $this->expectException(\LogicException::class);

        $this->contributor->export(self::ALICE);
    }
}

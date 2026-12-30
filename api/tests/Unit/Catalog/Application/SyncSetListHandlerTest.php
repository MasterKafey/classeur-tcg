<?php

declare(strict_types=1);

namespace App\Tests\Unit\Catalog\Application;

use App\Catalog\Application\Command\SyncSetList;
use App\Catalog\Application\Command\SyncSetListHandler;
use App\Catalog\Application\Command\SyncSetListResult;
use App\Catalog\Domain\Exception\GameNotFound;
use App\Catalog\Domain\GameCode;
use App\Catalog\Domain\Port\SourceSet;
use App\Catalog\Domain\Set;
use App\Catalog\Domain\SetId;
use App\Catalog\Domain\SetOrigin;
use App\Catalog\Domain\SetStatus;
use App\Catalog\Infrastructure\Game\TaggedGameRegistry;
use App\Tests\Catalog\DetachedSetRepository;
use App\Tests\Catalog\FakeCatalogSource;
use App\Tests\Catalog\FakeGameModule;
use App\Tests\Catalog\SpyCatalogLogger;
use App\Tests\Shared\FrozenClock;
use PHPUnit\Framework\TestCase;

final class SyncSetListHandlerTest extends TestCase
{
    private DetachedSetRepository $sets;
    private FakeCatalogSource $source;
    private FakeCatalogSource $otherSource;
    private SpyCatalogLogger $logger;
    private SyncSetListHandler $handler;

    protected function setUp(): void
    {
        $this->sets = new DetachedSetRepository();
        $this->source = new FakeCatalogSource();
        $this->otherSource = new FakeCatalogSource();
        $this->logger = new SpyCatalogLogger();
        $registry = new TaggedGameRegistry([
            new FakeGameModule(source: $this->source),
            new FakeGameModule('magic', 'Magic', source: $this->otherSource),
        ]);
        $this->handler = new SyncSetListHandler($registry, $this->sets, $this->logger, new FrozenClock('2026-12-19 04:00:00+00:00'));
    }

    public function test_a_set_of_the_source_claiming_the_code_of_a_set_added_on_demand_moves_that_set_to_a_code_of_its_own(): void
    {
        $game = GameCode::fromString('yugioh');
        $reference = 'Set Card Lists:Token Pack Version 1.0 (TCG-EN)';
        $added = Set::addOnDemand(SetId::generate(), $game, SetOrigin::Yugipedia, 'TKN3', 'TKN3', 'EN', 'Token Pack Version 1.0', new \DateTimeImmutable('2008-08-18'), 7, $reference, new \DateTimeImmutable('2026-01-01 00:00:00+00:00'));
        $this->sets->seed($added);
        $this->sets->seed(Set::list(SetId::generate(), $game, 'TKN3-2', 'Taken', null, 1, 'Taken', new \DateTimeImmutable('2026-01-01')));
        $this->source->sets = [new SourceSet('TKN3', 'Some token pack', null, 12, 'Some token pack')];

        $result = ($this->handler)(new SyncSetList('yugioh'));

        self::assertEquals(new SyncSetListResult(created: 1, updated: 0, unchanged: 0), $result);
        // Same set (its holdings follow its id), never altered but for its stored code.
        $moved = $this->sets->get($added->id());
        self::assertSame(['TKN3-3', 'TKN3', 'Token Pack Version 1.0', 7, $reference, SetOrigin::Yugipedia], [$moved->code(), $moved->printedCode(), $moved->name(), $moved->declaredCardCount(), $moved->sourceRef(), $moved->origin()]);
        $claimed = $this->sets->findByCode($game, 'TKN3');
        self::assertNotNull($claimed);
        self::assertSame(['Some token pack', SetOrigin::Catalog], [$claimed->name(), $claimed->origin()]);
        self::assertContains('Catalog set added on demand moved to a code of its own', array_column($this->logger->entries, 'message'));

        // The next run finds the source set and leaves the moved one alone.
        self::assertEquals(new SyncSetListResult(0, 0, unchanged: 1), ($this->handler)(new SyncSetList('yugioh')));
        self::assertSame('TKN3-3', $this->sets->get($added->id())->code());
    }

    public function test_sync_set_list_creates_new_sets_updates_existing_and_never_deletes(): void
    {
        $game = GameCode::fromString('yugioh');
        $existing = Set::list(SetId::generate(), $game, 'MAMO', 'Old name', null, 10, 'Old ref', new \DateTimeImmutable('2026-01-01 00:00:00+00:00'));
        $existing->markSyncing(new \DateTimeImmutable('2026-01-01 00:00:00+00:00'));
        $existing->markReady(new \DateTimeImmutable('2026-01-01'));
        $unchanged = Set::list(SetId::generate(), $game, 'LOB', 'Legend of Blue Eyes', new \DateTimeImmutable('2002-03-08'), 126, 'Legend of Blue Eyes', new \DateTimeImmutable('2026-01-01 00:00:00+00:00'));
        $absent = Set::list(SetId::generate(), $game, 'GONE', 'No longer listed', null, 5, 'Gone', new \DateTimeImmutable('2026-01-01 00:00:00+00:00'));
        $this->sets->seed($existing);
        $this->sets->seed($unchanged);
        $this->sets->seed($absent);
        $this->source->sets = [
            new SourceSet('MAMO', 'Magnificent Mavens', new \DateTimeImmutable('2022-11-17'), 100, 'Magnificent Mavens'),
            new SourceSet('LOB', 'Legend of Blue Eyes', new \DateTimeImmutable('2002-03-08'), 126, 'Legend of Blue Eyes'),
            new SourceSet('sdk', 'Starter Deck: Kaiba', null, 50, 'Starter Deck: Kaiba'),
        ];

        $result = ($this->handler)(new SyncSetList('yugioh'));

        self::assertEquals(new SyncSetListResult(created: 1, updated: 1, unchanged: 1), $result);

        $mamo = $this->sets->get($existing->id());
        self::assertSame('Magnificent Mavens', $mamo->name());
        self::assertEquals(new \DateTimeImmutable('2022-11-17'), $mamo->releaseDate());
        self::assertSame(100, $mamo->declaredCardCount());
        self::assertSame('Magnificent Mavens', $mamo->sourceRef());
        self::assertSame(SetStatus::Ready, $mamo->status(), 'the listing never touches the content status');
        self::assertCount(2, $this->sets->saved, 'an unchanged set is not written again');

        $sdk = $this->sets->findByCode($game, 'SDK');
        self::assertNotNull($sdk);
        self::assertSame('SDK', $sdk->code());
        self::assertEquals(new \DateTimeImmutable('2026-12-19 04:00:00+00:00'), $sdk->statusChangedAt());
        self::assertSame('Starter Deck: Kaiba', $sdk->name());
        self::assertNull($sdk->releaseDate());
        self::assertSame(50, $sdk->declaredCardCount());
        self::assertSame('Starter Deck: Kaiba', $sdk->sourceRef());
        self::assertSame(SetStatus::Listed, $sdk->status());
        self::assertTrue($sdk->game()->equals($game));

        self::assertSame('No longer listed', $this->sets->get($absent->id())->name(), 'a set missing from the source is never deleted');
        self::assertSame('Legend of Blue Eyes', $this->sets->get($unchanged->id())->name());

        self::assertSame([], $this->otherSource->fetched);
        self::assertCount(1, $this->logger->entries);
        self::assertSame('info', $this->logger->entries[0]['level']);
        self::assertSame(['game' => 'yugioh', 'created' => 1, 'updated' => 1, 'unchanged' => 1, 'skipped' => 0], $this->logger->entries[0]['context']);
    }

    public function test_a_set_inserted_meanwhile_by_a_concurrent_run_is_read_again_and_updated(): void
    {
        $game = GameCode::fromString('yugioh');
        $other = Set::list(SetId::generate(), $game, 'RACE', 'Written by the other run', null, 1, 'old', new \DateTimeImmutable('2026-01-01 00:00:00+00:00'));
        $this->sets->insertedBeforeNextAdd = $other;
        $this->source->sets = [new SourceSet('RACE', 'Listing of the source', null, 5, 'new')];

        $result = ($this->handler)(new SyncSetList('yugioh'));

        self::assertEquals(new SyncSetListResult(created: 0, updated: 1, unchanged: 0), $result);
        $stored = $this->sets->findByCode($game, 'RACE');
        self::assertNotNull($stored);
        self::assertTrue($other->id()->equals($stored->id()), 'one row, the one of the other run');
        self::assertSame('Listing of the source', $stored->name());
        self::assertSame(5, $stored->declaredCardCount());
    }

    public function test_each_listing_field_alone_counts_as_an_update(): void
    {
        $game = GameCode::fromString('yugioh');
        $date = new \DateTimeImmutable('2020-01-01');
        foreach (['NAME', 'DATE', 'COUNT', 'REF'] as $code) {
            $this->sets->seed(Set::list(SetId::generate(), $game, $code, 'n', $date, 1, 'r', new \DateTimeImmutable('2026-01-01 00:00:00+00:00')));
        }
        $this->source->sets = [
            new SourceSet('NAME', 'changed', $date, 1, 'r'),
            new SourceSet('DATE', 'n', new \DateTimeImmutable('2020-01-02'), 1, 'r'),
            new SourceSet('COUNT', 'n', $date, 2, 'r'),
            new SourceSet('REF', 'n', $date, 1, 'changed'),
        ];

        $result = ($this->handler)(new SyncSetList('yugioh'));

        self::assertEquals(new SyncSetListResult(created: 0, updated: 4, unchanged: 0), $result);
    }

    public function test_a_date_appearing_or_disappearing_counts_as_an_update(): void
    {
        $game = GameCode::fromString('yugioh');
        $this->sets->seed(Set::list(SetId::generate(), $game, 'NODATE', 'n', null, 1, 'r', new \DateTimeImmutable('2026-01-01 00:00:00+00:00')));
        $this->sets->seed(Set::list(SetId::generate(), $game, 'DATED', 'n', new \DateTimeImmutable('2020-01-01'), 1, 'r', new \DateTimeImmutable('2026-01-01 00:00:00+00:00')));
        $this->source->sets = [
            new SourceSet('NODATE', 'n', new \DateTimeImmutable('2020-01-01'), 1, 'r'),
            new SourceSet('DATED', 'n', null, 1, 'r'),
        ];

        $result = ($this->handler)(new SyncSetList('yugioh'));

        self::assertEquals(new SyncSetListResult(created: 0, updated: 2, unchanged: 0), $result);
        self::assertNull($this->sets->findByCode($game, 'DATED')?->releaseDate());
    }

    public function test_sync_set_list_is_stable_for_duplicated_codes(): void
    {
        $small = new SourceSet('DUP', 'A reprint', null, 10, 'A reprint');
        $big = new SourceSet('DUP', 'Z original', null, 60, 'Z original');
        $tieA = new SourceSet('TIE', 'Tie B', null, 5, 'Tie B');
        $tieB = new SourceSet('tie', 'Tie A', null, 5, 'Tie A');

        $this->source->sets = [$small, $big, $tieA, $tieB];
        $first = ($this->handler)(new SyncSetList('yugioh'));

        $game = GameCode::fromString('yugioh');
        self::assertEquals(new SyncSetListResult(created: 2, updated: 0, unchanged: 0), $first);
        $dup = $this->sets->findByCode($game, 'DUP');
        self::assertNotNull($dup);
        self::assertSame('Z original', $dup->sourceRef());
        self::assertSame(60, $dup->declaredCardCount());
        self::assertSame('Tie A', $this->sets->findByCode($game, 'TIE')?->sourceRef());
        self::assertCount(2, $this->sets->search($game, '', 25));

        $this->source->sets = [$tieB, $tieA, $big, $small];
        $second = ($this->handler)(new SyncSetList('yugioh'));

        self::assertEquals(new SyncSetListResult(created: 0, updated: 0, unchanged: 2), $second);
        self::assertSame('Z original', $this->sets->findByCode($game, 'DUP')?->sourceRef());
        self::assertSame('Tie A', $this->sets->findByCode($game, 'TIE')?->sourceRef());
    }

    public function test_codes_differing_by_case_or_spaces_are_the_same_set(): void
    {
        $this->source->sets = [
            new SourceSet(' lob ', 'Lower', null, 5, 'b'),
            new SourceSet('LOB', 'Upper', null, 9, 'a'),
            new SourceSet('sdk-2', 'Lower with hyphen', null, 1, 'x'),
            new SourceSet('SDK-2', 'Upper with hyphen', null, 2, 'y'),
        ];

        $result = ($this->handler)(new SyncSetList('yugioh'));

        self::assertEquals(new SyncSetListResult(created: 2, updated: 0, unchanged: 0), $result);
        self::assertSame('Upper', $this->sets->findByCode(GameCode::fromString('yugioh'), 'LOB')?->name());
        self::assertSame('Upper with hyphen', $this->sets->findByCode(GameCode::fromString('yugioh'), 'SDK-2')?->name());
    }

    public function test_a_code_unfit_for_storage_is_skipped_and_logged_without_stopping_the_list(): void
    {
        $this->source->sets = [
            new SourceSet('ABCDEFGHIJKLM', 'Thirteen characters', null, 1, 'a'),
            new SourceSet('ABCDEFGHIJKL', 'Twelve characters', null, 1, 'b'),
            new SourceSet('ABÉ', 'Accented', null, 1, 'c'),
            new SourceSet('A.B', 'Dotted', null, 1, 'd'),
            new SourceSet('  ', 'Blank', null, 1, 'e'),
            new SourceSet('MAMO', 'Magnificent Mavens', null, 100, 'f'),
        ];

        $result = ($this->handler)(new SyncSetList('yugioh'));

        self::assertEquals(new SyncSetListResult(created: 2, updated: 0, unchanged: 0, skipped: 4), $result);
        self::assertNotNull($this->sets->findByCode(GameCode::fromString('yugioh'), 'ABCDEFGHIJKL'));
        self::assertNotNull($this->sets->findByCode(GameCode::fromString('yugioh'), 'MAMO'));
        self::assertCount(2, $this->sets->saved);
        self::assertSame(
            ['ABCDEFGHIJKLM', 'ABÉ', 'A.B', ''],
            array_map(static fn (array $entry): mixed => $entry['context']['code'], $this->logger->warnings()),
        );
        self::assertSame('Catalog set code unfit for storage, set skipped', $this->logger->warnings()[0]['message']);
        self::assertSame(['game' => 'yugioh', 'code' => 'ABÉ'], $this->logger->warnings()[1]['context']);
        self::assertSame(['game' => 'yugioh', 'created' => 2, 'updated' => 0, 'unchanged' => 0, 'skipped' => 4], $this->logger->entries[4]['context']);
    }

    public function test_a_numeric_set_code_is_kept_as_a_string(): void
    {
        $this->source->sets = [new SourceSet('2024', 'Year set', null, 3, 'Year set')];

        $first = ($this->handler)(new SyncSetList('yugioh'));
        $second = ($this->handler)(new SyncSetList('yugioh'));

        self::assertEquals(new SyncSetListResult(created: 1, updated: 0, unchanged: 0), $first);
        self::assertEquals(new SyncSetListResult(created: 0, updated: 0, unchanged: 1), $second);
        self::assertSame('2024', $this->sets->findByCode(GameCode::fromString('yugioh'), '2024')?->code());
    }

    public function test_the_sets_belong_to_the_synchronised_game_only(): void
    {
        $this->otherSource->sets = [new SourceSet('MAMO', 'Other game set', null, 3, 'x')];

        ($this->handler)(new SyncSetList('magic'));

        self::assertNull($this->sets->findByCode(GameCode::fromString('yugioh'), 'MAMO'));
        self::assertSame('Other game set', $this->sets->findByCode(GameCode::fromString('magic'), 'MAMO')?->name());
    }

    public function test_a_set_whose_code_changed_at_the_source_is_found_by_its_reference_and_keeps_its_code(): void
    {
        $this->source->stableSetRefs = true;
        $game = GameCode::fromString('yugioh');
        $stored = Set::list(SetId::generate(), $game, 'RVD', 'Rivalités Destinées', null, 244, 'sv10', new \DateTimeImmutable('2026-01-01 00:00:00+00:00'));
        $this->sets->seed($stored);
        $this->source->sets = [new SourceSet('DRI', 'Rivalités Destinées', null, 245, 'sv10')];

        $result = ($this->handler)(new SyncSetList('yugioh'));

        self::assertEquals(new SyncSetListResult(created: 0, updated: 1, unchanged: 0), $result);
        $kept = $this->sets->get($stored->id());
        self::assertSame('RVD', $kept->code(), 'the stored code is kept');
        self::assertSame(245, $kept->declaredCardCount());
        self::assertNull($this->sets->findByCode($game, 'DRI'), 'no duplicate');
        self::assertCount(1, $this->sets->search($game, '', 25));

        $again = ($this->handler)(new SyncSetList('yugioh'));
        self::assertEquals(new SyncSetListResult(created: 0, updated: 0, unchanged: 1), $again);
    }

    public function test_two_sets_swapping_their_codes_at_the_source_keep_their_own_rows(): void
    {
        $this->source->stableSetRefs = true;
        $game = GameCode::fromString('yugioh');
        $a = Set::list(SetId::generate(), $game, 'AAA', 'Set A', null, 1, 'ref-a', new \DateTimeImmutable('2026-01-01 00:00:00+00:00'));
        $b = Set::list(SetId::generate(), $game, 'BBB', 'Set B', null, 2, 'ref-b', new \DateTimeImmutable('2026-01-01 00:00:00+00:00'));
        $this->sets->seed($a);
        $this->sets->seed($b);
        $this->source->sets = [new SourceSet('BBB', 'Set A', null, 1, 'ref-a'), new SourceSet('AAA', 'Set B', null, 2, 'ref-b')];

        $result = ($this->handler)(new SyncSetList('yugioh'));

        self::assertEquals(new SyncSetListResult(created: 0, updated: 0, unchanged: 2), $result);
        self::assertSame(['AAA', 'ref-a'], [$this->sets->get($a->id())->code(), $this->sets->get($a->id())->sourceRef()]);
        self::assertSame(['BBB', 'ref-b'], [$this->sets->get($b->id())->code(), $this->sets->get($b->id())->sourceRef()]);
    }

    public function test_a_new_set_taking_the_code_of_a_still_listed_set_is_skipped_without_touching_it(): void
    {
        $this->source->stableSetRefs = true;
        $game = GameCode::fromString('yugioh');
        // dp7 was stored as TEM; the source now gives TEM to swsh3 and another code to dp7.
        $stored = Set::list(SetId::generate(), $game, 'TEM', 'Tempête', null, 100, 'dp7', new \DateTimeImmutable('2026-01-01 00:00:00+00:00'));
        $this->sets->seed($stored);
        $this->source->sets = [
            new SourceSet('TEM', 'Ténèbres Embrasées', null, 189, 'swsh3'),
            new SourceSet('DP7', 'Tempête', null, 100, 'dp7'),
        ];

        $result = ($this->handler)(new SyncSetList('yugioh'));

        self::assertEquals(new SyncSetListResult(created: 0, updated: 0, unchanged: 1, skipped: 1), $result);
        $kept = $this->sets->get($stored->id());
        self::assertSame(['TEM', 'dp7', 'Tempête', 100], [$kept->code(), $kept->sourceRef(), $kept->name(), $kept->declaredCardCount()]);
        self::assertNull($this->sets->findByCode($game, 'DP7'));
        self::assertNull($this->sets->findBySourceRef($game, 'swsh3'));
        self::assertCount(1, $this->sets->search($game, '', 25));
        self::assertSame([], $this->sets->saved, 'the stored set is never written');
        $warnings = $this->logger->warnings();
        self::assertCount(1, $warnings);
        self::assertSame(['game' => 'yugioh', 'code' => 'TEM', 'sourceRef' => 'swsh3', 'heldBy' => 'dp7'], $warnings[0]['context']);
    }

    public function test_a_reference_listed_under_several_codes_falls_back_to_the_codes(): void
    {
        $game = GameCode::fromString('yugioh');
        $one = Set::list(SetId::generate(), $game, 'DL09', 'Duelist League', null, 1, 'Duelist League', new \DateTimeImmutable('2026-01-01 00:00:00+00:00'));
        $this->sets->seed($one);
        $this->source->sets = [
            new SourceSet('DL09', 'Duelist League', null, 1, 'Duelist League'),
            new SourceSet('DL11', 'Duelist League', null, 3, 'Duelist League'),
        ];

        $result = ($this->handler)(new SyncSetList('yugioh'));

        self::assertEquals(new SyncSetListResult(created: 1, updated: 0, unchanged: 1), $result);
        self::assertSame('DL09', $this->sets->get($one->id())->code());
        self::assertSame(3, $this->sets->findByCode($game, 'DL11')?->declaredCardCount());
    }

    public function test_a_new_set_taking_the_code_of_an_unlisted_set_is_skipped_without_touching_it(): void
    {
        $this->source->stableSetRefs = true;
        $game = GameCode::fromString('yugioh');
        // dp7 is stored as TEM and missing from this listing (its detail failed); swsh3 now gets TEM.
        $stored = Set::list(SetId::generate(), $game, 'TEM', 'Tempête', null, 100, 'dp7', new \DateTimeImmutable('2026-01-01 00:00:00+00:00'));
        $this->sets->seed($stored);
        $this->source->sets = [new SourceSet('TEM', 'Ténèbres Embrasées', null, 189, 'swsh3')];

        $result = ($this->handler)(new SyncSetList('yugioh'));

        self::assertEquals(new SyncSetListResult(created: 0, updated: 0, unchanged: 0, skipped: 1), $result);
        $kept = $this->sets->get($stored->id());
        self::assertSame(['TEM', 'dp7', 'Tempête', 100], [$kept->code(), $kept->sourceRef(), $kept->name(), $kept->declaredCardCount()]);
        self::assertNull($this->sets->findBySourceRef($game, 'swsh3'));
        self::assertSame([], $this->sets->saved, 'the stored set is never written');
        $warnings = $this->logger->warnings();
        self::assertCount(1, $warnings);
        self::assertSame('Catalog set code held by another set, set skipped', $warnings[0]['message']);
        self::assertSame(['game' => 'yugioh', 'code' => 'TEM', 'sourceRef' => 'swsh3', 'heldBy' => 'dp7'], $warnings[0]['context']);
    }

    public function test_without_stable_references_a_renamed_set_takes_its_new_reference_and_a_new_code_sharing_the_old_name_is_created(): void
    {
        $game = GameCode::fromString('yugioh');
        $stored = Set::list(SetId::generate(), $game, 'AAA', 'Promo Pack', null, 5, 'Promo Pack', new \DateTimeImmutable('2026-01-01 00:00:00+00:00'));
        $this->sets->seed($stored);
        $this->source->sets = [
            new SourceSet('AAA', 'Promo Pack 1', null, 5, 'Promo Pack 1'),
            new SourceSet('BBB', 'Promo Pack', null, 7, 'Promo Pack'),
        ];

        $result = ($this->handler)(new SyncSetList('yugioh'));

        self::assertEquals(new SyncSetListResult(created: 1, updated: 1, unchanged: 0), $result);
        $kept = $this->sets->get($stored->id());
        self::assertSame(['AAA', 'Promo Pack 1', 'Promo Pack 1', 5], [$kept->code(), $kept->name(), $kept->sourceRef(), $kept->declaredCardCount()]);
        $created = $this->sets->findByCode($game, 'BBB');
        self::assertNotNull($created);
        self::assertSame(['Promo Pack', 7], [$created->sourceRef(), $created->declaredCardCount()]);
        self::assertSame([], $this->logger->warnings());
    }

    public function test_without_stable_references_a_new_code_reusing_a_stored_reference_is_a_new_set(): void
    {
        $game = GameCode::fromString('yugioh');
        $stored = Set::list(SetId::generate(), $game, 'AAA', 'X', null, 5, 'X', new \DateTimeImmutable('2026-01-01 00:00:00+00:00'));
        $this->sets->seed($stored);
        $this->source->sets = [new SourceSet('BBB', 'X', null, 9, 'X')];

        $result = ($this->handler)(new SyncSetList('yugioh'));

        self::assertEquals(new SyncSetListResult(created: 1, updated: 0, unchanged: 0), $result);
        $kept = $this->sets->get($stored->id());
        self::assertSame(['AAA', 'X', 5], [$kept->code(), $kept->sourceRef(), $kept->declaredCardCount()]);
        self::assertSame(9, $this->sets->findByCode($game, 'BBB')?->declaredCardCount());
        self::assertSame(['BBB'], array_map(static fn (Set $set): string => $set->code(), $this->sets->saved), 'only the new set is written');
    }

    public function test_unknown_game_is_refused(): void
    {
        $this->expectException(GameNotFound::class);

        ($this->handler)(new SyncSetList('pokemon'));
    }

    public function test_invalid_game_code_is_an_unknown_game(): void
    {
        $this->expectException(GameNotFound::class);

        ($this->handler)(new SyncSetList('Not a game!'));
    }
}

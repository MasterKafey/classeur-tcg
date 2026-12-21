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

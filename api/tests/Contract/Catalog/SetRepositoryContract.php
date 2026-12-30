<?php

declare(strict_types=1);

namespace App\Tests\Contract\Catalog;

use App\Catalog\Domain\Exception\SetNotFound;
use App\Catalog\Domain\GameCode;
use App\Catalog\Domain\Port\SetDemandRepository;
use App\Catalog\Domain\Port\SetRepository;
use App\Catalog\Domain\RegionalCodes;
use App\Catalog\Domain\Set;
use App\Catalog\Domain\SetId;
use App\Catalog\Domain\SetOrigin;
use App\Catalog\Domain\SetStatus;
use App\Catalog\Domain\SyncError;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Behaviour every SetRepository implementation must honour (in-memory and Doctrine alike).
 */
trait SetRepositoryContract
{
    abstract protected function setRepository(): SetRepository;

    /**
     * Shares its storage with the set repository: a demand makes a set tracked.
     */
    abstract protected function demandRepository(): SetDemandRepository;

    /**
     * Forgets what the repository may hold in memory, so that the next read really goes to the storage.
     */
    protected function forgetLoadedSets(): void
    {
    }

    private function newSet(string $code, string $name, ?string $releaseDate = null, string $game = 'yugioh'): Set
    {
        return Set::list(
            SetId::generate(),
            GameCode::fromString($game),
            $code,
            $name,
            null === $releaseDate ? null : new \DateTimeImmutable($releaseDate),
            10,
            $name,
            new \DateTimeImmutable('2026-01-01 00:00:00+00:00'),
        );
    }

    private function saved(string $code, string $name, ?string $releaseDate = null): Set
    {
        $set = $this->newSet($code, $name, $releaseDate);
        $this->setRepository()->save($set);

        return $set;
    }

    /**
     * @param list<Set> $sets
     *
     * @return list<string>
     */
    private function codes(array $sets): array
    {
        return array_map(static fn (Set $set): string => $set->code(), $sets);
    }

    public function test_save_then_get_round_trips_every_field(): void
    {
        $set = $this->newSet('MAMO', 'Magnificent Mavens', '2024-02-02');
        $set->enable(true);
        $this->setRepository()->save($set);
        $this->forgetLoadedSets();

        $loaded = $this->setRepository()->get($set->id());

        self::assertTrue($set->id()->equals($loaded->id()));
        self::assertTrue($loaded->game()->equals(GameCode::fromString('yugioh')));
        self::assertSame('MAMO', $loaded->code());
        self::assertSame('Magnificent Mavens', $loaded->name());
        self::assertSame('2024-02-02', $loaded->releaseDate()?->format('Y-m-d'));
        self::assertSame(10, $loaded->declaredCardCount());
        self::assertSame('Magnificent Mavens', $loaded->sourceRef());
        self::assertSame(SetStatus::Listed, $loaded->status());
        self::assertNull($loaded->contentSyncedAt());
        self::assertNull($loaded->syncError());
        self::assertTrue($loaded->enabledByAdmin());
        self::assertEquals(new \DateTimeImmutable('2026-01-01 00:00:00+00:00'), $loaded->statusChangedAt());
    }

    public function test_status_changed_at_is_persisted(): void
    {
        $repository = $this->setRepository();
        $set = $this->saved('MAMO', 'Magnificent Mavens');
        $set->markSyncing(new \DateTimeImmutable('2026-03-01 09:30:00+00:00'));
        $repository->save($set);
        $this->forgetLoadedSets();

        self::assertEquals(new \DateTimeImmutable('2026-03-01 09:30:00+00:00'), $repository->get($set->id())->statusChangedAt());
    }

    public function test_of_ids_loads_the_known_sets_in_the_given_order(): void
    {
        $repository = $this->setRepository();
        $a = $this->saved('AAA', 'First');
        $b = $this->saved('BBB', 'Second');
        $c = $this->saved('CCC', 'Third');
        $this->forgetLoadedSets();

        $found = $repository->ofIds([$c->id(), SetId::generate(), $a->id(), $c->id()]);

        self::assertSame(['CCC', 'AAA'], $this->codes($found));
        self::assertNotContains($b->code(), $this->codes($found));
        self::assertSame([], $repository->ofIds([]));
    }

    public function test_sync_outcome_is_persisted(): void
    {
        $repository = $this->setRepository();
        $set = $this->saved('MAMO', 'Magnificent Mavens');
        $set->markQueued(new \DateTimeImmutable('2026-01-01 00:00:00+00:00'));
        $set->markSyncing(new \DateTimeImmutable('2026-01-01 00:00:00+00:00'));
        $set->markFailed(SyncError::SourceUnavailable, new \DateTimeImmutable('2026-01-01 00:00:00+00:00'));
        $repository->save($set);
        $this->forgetLoadedSets();

        $failed = $repository->get($set->id());
        self::assertSame(SetStatus::Failed, $failed->status());
        self::assertSame(SyncError::SourceUnavailable, $failed->syncError());

        $failed->markSyncing(new \DateTimeImmutable('2026-01-01 00:00:00+00:00'));
        $failed->markReady(new \DateTimeImmutable('2026-03-01 10:00:00+00:00'));
        $repository->save($failed);
        $this->forgetLoadedSets();

        $ready = $repository->get($set->id());
        self::assertSame(SetStatus::Ready, $ready->status());
        self::assertNull($ready->syncError());
        self::assertEquals(new \DateTimeImmutable('2026-03-01 10:00:00+00:00'), $ready->contentSyncedAt());
    }

    public function test_get_unknown_set_fails(): void
    {
        $this->expectException(SetNotFound::class);
        $this->setRepository()->get(SetId::generate());
    }

    public function test_find_by_code_is_scoped_to_the_game(): void
    {
        $repository = $this->setRepository();
        $set = $this->saved('MAMO', 'Magnificent Mavens');

        $found = $repository->findByCode(GameCode::fromString('yugioh'), 'MAMO');
        self::assertNotNull($found);
        self::assertTrue($set->id()->equals($found->id()));
        self::assertNull($repository->findByCode(GameCode::fromString('yugioh'), 'NOPE'));
        self::assertNull($repository->findByCode(GameCode::fromString('magic'), 'MAMO'));
    }

    private function onDemand(string $code, string $printedCode, string $sourceRef, ?string $region = 'JP'): Set
    {
        return Set::addOnDemand(
            SetId::generate(),
            GameCode::fromString('yugioh'),
            SetOrigin::Yugipedia,
            $code,
            $printedCode,
            $region,
            'Structure Deck: Kaiba Volume 2',
            new \DateTimeImmutable('2003-12-11'),
            57,
            $sourceRef,
            new \DateTimeImmutable('2026-01-01 00:00:00+00:00'),
        );
    }

    public function test_a_set_added_on_demand_keeps_its_origin_region_and_printed_code(): void
    {
        $repository = $this->setRepository();
        $added = $this->onDemand('SK2', 'SK2', 'Set Card Lists:Structure Deck: Kaiba Volume 2 (OCG-JP)');
        self::assertTrue($repository->add($added));
        $renamed = $this->onDemand('TKN4-2', 'TKN4', 'Set Card Lists:Battle City Tournament Kit (TCG-EN)', null);
        $repository->save($renamed);
        $this->forgetLoadedSets();

        $loaded = $repository->get($added->id());
        self::assertSame(SetOrigin::Yugipedia, $loaded->origin());
        self::assertFalse($loaded->comesFromGameSource());
        self::assertSame('JP', $loaded->region());
        self::assertSame('SK2', $loaded->printedCode());

        $other = $repository->get($renamed->id());
        self::assertSame('TKN4-2', $other->code());
        self::assertSame('TKN4', $other->printedCode());
        self::assertNull($other->region());

        $listed = $this->saved('LOB', 'Legend of Blue Eyes White Dragon');
        $this->forgetLoadedSets();
        $plain = $repository->get($listed->id());
        self::assertSame(SetOrigin::Catalog, $plain->origin());
        self::assertTrue($plain->comesFromGameSource());
        self::assertNull($plain->region());
        self::assertSame('LOB', $plain->printedCode());
    }

    public function test_the_same_reference_of_one_origin_is_added_once_whatever_the_code(): void
    {
        $repository = $this->setRepository();
        $reference = 'Set Card Lists:Structure Deck: Kaiba Volume 2 (OCG-JP)';
        self::assertTrue($repository->add($this->onDemand('SK2-JP', 'SK2', $reference)));

        self::assertFalse($repository->add($this->onDemand('SK2-JP-2', 'SK2', $reference)), 'a concurrent addition of the same list');
        // Sets of the game's source may share a reference (the set name of YGOPRODeck).
        self::assertTrue($repository->add(Set::list(SetId::generate(), GameCode::fromString('yugioh'), 'AAA', 'A', null, 1, 'Same name', new \DateTimeImmutable('2026-01-01'))));
        self::assertTrue($repository->add(Set::list(SetId::generate(), GameCode::fromString('yugioh'), 'BBB', 'B', null, 1, 'Same name', new \DateTimeImmutable('2026-01-01'))));
    }

    public function test_a_set_added_on_demand_moved_to_another_code_keeps_its_id_printed_code_and_author(): void
    {
        $repository = $this->setRepository();
        $added = Set::addOnDemand(SetId::generate(), GameCode::fromString('yugioh'), SetOrigin::Yugipedia, 'TKN3', 'TKN3', 'EN', 'Token Pack Version 1.0', null, 7, 'Set Card Lists:Token Pack Version 1.0 (TCG-EN)', new \DateTimeImmutable('2026-01-01 00:00:00+00:00'), '0197c4e0-5f3a-7b2c-9d1e-8a4b6c2d1e0f');
        self::assertTrue($repository->add($added));
        $this->forgetLoadedSets();
        $stored = $repository->get($added->id());
        $stored->moveToCode('TKN3-2');
        $repository->save($stored);
        $this->forgetLoadedSets();

        $loaded = $repository->get($added->id());
        self::assertSame(['TKN3-2', 'TKN3', '0197c4e0-5f3a-7b2c-9d1e-8a4b6c2d1e0f'], [$loaded->code(), $loaded->printedCode(), $loaded->addedBy()]);
        self::assertNull($repository->findByCode(GameCode::fromString('yugioh'), 'TKN3'));
        self::assertSame(['TKN3-2'], $this->codes($repository->search(GameCode::fromString('yugioh'), 'tkn3', 25)));
    }

    public function test_the_sets_a_user_added_are_listed_then_forgotten_with_the_account(): void
    {
        $repository = $this->setRepository();
        $user = '0197c4e0-5f3a-7b2c-9d1e-8a4b6c2d1e0f';
        $other = '0197c4e0-5f3a-7b2c-9d1e-8a4b6c2d1e10';
        $mine = Set::addOnDemand(SetId::generate(), GameCode::fromString('yugioh'), SetOrigin::Yugipedia, 'SK2-JP', 'SK2', 'JP', 'Structure Deck: Kaiba Volume 2', null, 57, 'Set Card Lists:A (OCG-JP)', new \DateTimeImmutable('2026-01-01 00:00:00+00:00'), $user);
        $theirs = Set::addOnDemand(SetId::generate(), GameCode::fromString('yugioh'), SetOrigin::Yugipedia, 'TKN3', 'TKN3', 'EN', 'Token Pack Version 1.0', null, 7, 'Set Card Lists:B (TCG-EN)', new \DateTimeImmutable('2026-01-01 00:00:00+00:00'), $other);
        self::assertTrue($repository->add($mine));
        self::assertTrue($repository->add($theirs));
        $this->forgetLoadedSets();

        self::assertSame(['SK2-JP'], array_map(static fn (Set $set): string => $set->code(), $repository->addedBy($user)));

        $repository->forgetAuthor($user);
        $repository->forgetAuthor($user);
        $this->forgetLoadedSets();

        self::assertSame([], $repository->addedBy($user));
        self::assertNull($repository->get($mine->id())->addedBy(), 'the set stays in the catalogue, without its author');
        self::assertSame($other, $repository->get($theirs->id())->addedBy());
    }

    public function test_find_by_origin_ref_is_exact_and_scoped_to_the_origin(): void
    {
        $repository = $this->setRepository();
        $added = $this->onDemand('SK2', 'SK2', 'Set Card Lists:Structure Deck: Kaiba Volume 2 (OCG-JP)');
        $repository->save($added);
        // A set of the game's source with the same reference is another set.
        $this->saved('SDKV', 'Set Card Lists:Battle City Tournament Kit (TCG-EN)');
        $this->forgetLoadedSets();

        $found = $repository->findByOriginRef(GameCode::fromString('yugioh'), SetOrigin::Yugipedia, 'Set Card Lists:Structure Deck: Kaiba Volume 2 (OCG-JP)');
        self::assertNotNull($found);
        self::assertTrue($added->id()->equals($found->id()));
        self::assertNull($repository->findByOriginRef(GameCode::fromString('yugioh'), SetOrigin::Yugipedia, 'Set Card Lists:Battle City Tournament Kit (TCG-EN)'));
        self::assertNull($repository->findByOriginRef(GameCode::fromString('magic'), SetOrigin::Yugipedia, 'Set Card Lists:Structure Deck: Kaiba Volume 2 (OCG-JP)'));
    }

    public function test_search_finds_a_set_by_its_printed_code(): void
    {
        $repository = $this->setRepository();
        $repository->save($this->onDemand('TKN4-2', 'TKN4', 'Set Card Lists:Battle City Tournament Kit (TCG-EN)', null));
        $this->forgetLoadedSets();

        self::assertSame(['TKN4-2'], $this->codes($repository->search(GameCode::fromString('yugioh'), 'tkn4', 25)));
    }

    public function test_find_by_source_ref_scoped_to_the_game_and_only_when_unique(): void
    {
        $repository = $this->setRepository();
        $set = $this->saved('RVD', 'sv10');
        $this->saved('DUP1', 'shared ref');
        $this->saved('DUP2', 'shared ref');
        $this->forgetLoadedSets();

        $found = $repository->findBySourceRef(GameCode::fromString('yugioh'), 'sv10');
        self::assertNotNull($found);
        self::assertTrue($set->id()->equals($found->id()));
        self::assertNull($repository->findBySourceRef(GameCode::fromString('yugioh'), 'SV10'), 'the reference is exact');
        self::assertNull($repository->findBySourceRef(GameCode::fromString('magic'), 'sv10'));
        self::assertNull($repository->findBySourceRef(GameCode::fromString('yugioh'), 'nope'));
        self::assertNull($repository->findBySourceRef(GameCode::fromString('yugioh'), 'shared ref'), 'two sets share it: none');
    }

    public function test_search_ranks_exact_code_then_code_prefix_then_names_then_by_date(): void
    {
        $repository = $this->setRepository();
        $this->saved('ZZZ1', 'Maze of Memories', '2020-01-01');       // name prefix, older
        $this->saved('ZZZ2', 'Mazes Again', '2023-01-01');            // name prefix, newer
        $this->saved('ZZZ3', 'The Maze Returns', '2021-01-01');       // name contains
        $this->saved('MAZ', 'Another Thing', '2019-01-01');           // code prefix only
        $this->saved('MAZE', 'Whatever', '2018-01-01');               // exact code
        $this->saved('QQQ1', 'Unrelated', '2024-01-01');
        $this->saved('ZZZ4', 'M-a.z e Dotted', null);                 // normalized prefix, no date
        $this->forgetLoadedSets();

        $found = $repository->search(GameCode::fromString('yugioh'), 'maze', 25);

        // 1) code equals, 2) code starts with, 3) name starts with (newest first, undated last), 4) other matches.
        self::assertSame(['MAZE', 'ZZZ2', 'ZZZ1', 'ZZZ4', 'ZZZ3'], $this->codes($found));

        $withCodePrefix = $repository->search(GameCode::fromString('yugioh'), 'MAZ', 25);
        self::assertSame(['MAZ', 'MAZE', 'ZZZ2', 'ZZZ1', 'ZZZ4', 'ZZZ3'], $this->codes($withCodePrefix));
    }

    public function test_search_ignores_punctuation_and_case_and_respects_the_limit(): void
    {
        $repository = $this->setRepository();
        $this->saved('LOB', 'Legend of Blue-Eyes', '2002-03-08');
        $this->saved('LDK2', 'Legendary Decks II', '2013-01-01');

        $found = $repository->search(GameCode::fromString('yugioh'), 'LEGEND  of', 25);
        self::assertSame(['LOB'], $this->codes($found));

        self::assertCount(1, $repository->search(GameCode::fromString('yugioh'), 'legend', 1));
        self::assertSame([], $repository->search(GameCode::fromString('magic'), 'legend', 25));
    }

    public function test_search_treats_wildcards_as_text(): void
    {
        $this->saved('MAMO', 'Magnificent Mavens', '2024-02-02');

        self::assertSame([], $this->setRepository()->search(GameCode::fromString('yugioh'), '%%', 25));
        self::assertSame([], $this->setRepository()->search(GameCode::fromString('yugioh'), '.*', 25));
    }

    public function test_search_follows_a_renamed_set(): void
    {
        $repository = $this->setRepository();
        $set = $this->saved('MAMO', 'Old Name');
        $set->updateListing('Brand New', null, 10, 'Brand New');
        $repository->save($set);
        $this->forgetLoadedSets();

        self::assertSame([], $repository->search(GameCode::fromString('yugioh'), 'old', 25));
        self::assertSame(['MAMO'], $this->codes($repository->search(GameCode::fromString('yugioh'), 'brand', 25)));
    }

    /**
     * @param list<string> $expected
     */
    #[DataProvider('tolerantQueries')]
    public function test_search_ignores_spacing_punctuation_accents_zeros_and_word_order(string $q, array $expected): void
    {
        $this->saved('SD6', "Structure Deck: Spellcaster's Judgment", '2004-10-01');
        $this->saved('SD09', "Structure Deck: Dinosaur's Rage", '2007-03-01');
        $this->saved('SIT-TG', 'Tempête Argentée Galerie des Dresseurs', '2022-11-11');
        $this->saved('LOB', 'Legend of Blue-Eyes White Dragon', '2002-03-08');
        $this->forgetLoadedSets();

        self::assertSame($expected, $this->codes($this->setRepository()->search(GameCode::fromString('yugioh'), $q, 25)));
    }

    /**
     * @return iterable<string, array{string, list<string>}>
     */
    public static function tolerantQueries(): iterable
    {
        yield 'zero added to the code' => ['SD06', ['SD6']];
        yield 'zero removed from the code' => ['sd9', ['SD09']];
        yield 'code with a space' => ['SD 6', ['SD6']];
        yield 'code with a hyphen' => ['sd-6', ['SD6']];
        yield 'hyphenated code typed in one word' => ['sittg', ['SIT-TG']];
        yield 'words missing between' => ['Spellcaster Judgment', ['SD6']];
        yield 'words out of order, partial' => ['judg spellca', ['SD6']];
        yield 'without the apostrophe' => ['spellcasters', ['SD6']];
        yield 'with a typographic apostrophe' => ['spellcaster’s', ['SD6']];
        yield 'hyphen in the name' => ['eyes blue', ['LOB']];
        yield 'accents left out' => ['tempete argentee', ['SIT-TG']];
        yield 'accents typed' => ['ARGENTÉE', ['SIT-TG']];
        yield 'name word and code' => ['judgment sd6', ['SD6']];
        yield 'one word matching nothing' => ['spellcaster dinosaur', []];
    }

    public function test_regional_codes_are_persisted_and_replaced(): void
    {
        $repository = $this->setRepository();
        $set = $this->newSet('LOB', 'Legend of Blue Eyes White Dragon', '2002-03-08');
        $set->changeRegionalCodes(RegionalCodes::fromArray(['fr' => 'LDD', 'pt' => 'LDB']));
        $repository->save($set);
        $this->forgetLoadedSets();

        $loaded = $repository->get($set->id());
        self::assertSame(['fr' => 'LDD', 'pt' => 'LDB'], $loaded->regionalCodes()->toArray());

        $loaded->changeRegionalCodes(RegionalCodes::fromArray(['it' => 'LDD']));
        $repository->save($loaded);
        $this->forgetLoadedSets();
        self::assertSame(['it' => 'LDD'], $repository->get($set->id())->regionalCodes()->toArray());
    }

    public function test_add_keeps_the_regional_codes(): void
    {
        $set = $this->newSet('SDK', 'Starter Deck: Kaiba');
        $set->changeRegionalCodes(RegionalCodes::fromArray(['fr' => 'DDK']));
        $this->setRepository()->add($set);
        $this->forgetLoadedSets();

        self::assertSame(['fr' => 'DDK'], $this->setRepository()->get($set->id())->regionalCodes()->toArray());
    }

    public function test_the_content_numbering_is_persisted_by_save_and_add(): void
    {
        $repository = $this->setRepository();
        $merged = $this->newSet('LOB', 'Legend of Blue Eyes White Dragon');
        $repository->save($merged);
        $merged->markQueued(new \DateTimeImmutable('2026-12-31 00:00:00+00:00'));
        $merged->markSyncing(new \DateTimeImmutable('2026-12-31 00:00:00+00:00'));
        $merged->markReady(new \DateTimeImmutable('2026-12-31 00:00:00+00:00'));
        $repository->save($merged);
        $added = $this->newSet('SDK', 'Starter Deck: Kaiba');
        $added->markQueued(new \DateTimeImmutable('2026-12-31 00:00:00+00:00'));
        $added->markSyncing(new \DateTimeImmutable('2026-12-31 00:00:00+00:00'));
        $added->markReady(new \DateTimeImmutable('2026-12-31 00:00:00+00:00'));
        $repository->add($added);
        $listed = $this->newSet('SDY', 'Starter Deck: Yugi');
        $repository->add($listed);
        $this->forgetLoadedSets();

        self::assertTrue($repository->get($merged->id())->hasCurrentContentNumbering());
        self::assertTrue($repository->get($added->id())->hasCurrentContentNumbering());
        self::assertFalse($repository->get($listed->id())->hasCurrentContentNumbering());
    }

    public function test_search_finds_a_set_by_its_regional_code_ranked_like_its_own_code(): void
    {
        $repository = $this->setRepository();
        $lob = $this->newSet('LOB', 'Legend of Blue Eyes White Dragon', '2002-03-08');
        $lob->changeRegionalCodes(RegionalCodes::fromArray(['fr' => 'LDD', 'pt' => 'LDB']));
        $repository->save($lob);
        $sdk = $this->newSet('SDK', 'Starter Deck: Kaiba', '2002-03-29');
        $sdk->changeRegionalCodes(RegionalCodes::fromArray(['fr' => 'DDK']));
        $repository->save($sdk);
        $this->saved('LDDX', 'Newer code starting the same', '2024-01-01');
        $this->saved('QQQ', 'Ladder Deck', '2025-01-01');
        $this->forgetLoadedSets();
        $game = GameCode::fromString('yugioh');

        self::assertSame(['LOB', 'LDDX'], $this->codes($repository->search($game, 'LDD', 25)), 'the alias first, as an exact code would be');
        self::assertSame(['LOB', 'LDDX'], $this->codes($repository->search($game, 'ldd', 25)));
        self::assertSame(['SDK'], $this->codes($repository->search($game, 'DDK', 25)));
        self::assertSame(['LOB'], $this->codes($repository->search($game, 'ldb', 25)));
        self::assertSame(['LDDX', 'LOB'], $this->codes($repository->search($game, 'LD', 25)), 'a regional code starting with the query, like a code: newest first');
        self::assertSame(['LOB'], $this->codes($repository->search($game, 'blue ldd', 25)), 'a name word and the regional code');
    }

    public function test_search_forgets_a_regional_code_removed(): void
    {
        $repository = $this->setRepository();
        $set = $this->newSet('SDY', 'Starter Deck: Yugi');
        $set->changeRegionalCodes(RegionalCodes::fromArray(['fr' => 'DDY']));
        $repository->save($set);
        $set->changeRegionalCodes(RegionalCodes::none());
        $repository->save($set);
        $this->forgetLoadedSets();

        self::assertSame([], $repository->search(GameCode::fromString('yugioh'), 'DDY', 25));
    }

    public function test_of_game_lists_every_set_of_the_game_by_code(): void
    {
        $this->saved('SDY', 'Starter Deck: Yugi');
        $this->saved('LOB', 'Legend');
        $this->setRepository()->save($this->newSet('M10', 'Magic 2010', null, 'magic'));
        $this->forgetLoadedSets();

        self::assertSame(['LOB', 'SDY'], $this->codes($this->setRepository()->ofGame(GameCode::fromString('yugioh'))));
    }

    public function test_search_puts_the_exact_code_before_its_zero_variant_and_the_longer_codes(): void
    {
        $this->saved('SD60', 'Sixty', '2024-01-01');
        $this->saved('SD06', 'Padded', '2023-01-01');
        $this->saved('SD6', 'Plain', '2004-01-01');
        $this->forgetLoadedSets();

        self::assertSame(['SD6', 'SD06', 'SD60'], $this->codes($this->setRepository()->search(GameCode::fromString('yugioh'), 'sd6', 25)));
        self::assertSame(['SD06', 'SD6', 'SD60'], $this->codes($this->setRepository()->search(GameCode::fromString('yugioh'), 'sd06', 25)));
    }

    public function test_search_short_query_lists_the_most_recent_page_by_page(): void
    {
        $repository = $this->setRepository();
        for ($i = 1; $i <= 30; ++$i) {
            $this->saved(\sprintf('S%02d', $i), 'Set '.$i, \sprintf('2020-01-%02d', $i));
        }
        $this->saved('NODATE', 'Undated', null);
        $game = GameCode::fromString('yugioh');

        $found = $repository->search($game, ' a ', 25);

        self::assertCount(25, $found);
        self::assertSame('S30', $found[0]->code());
        self::assertSame('S06', $found[24]->code());
        self::assertSame(['S05', 'S04', 'S03', 'S02', 'S01', 'NODATE'], $this->codes($repository->search($game, '', 25, 25)));
        self::assertSame(['S28', 'S27'], $this->codes($repository->search($game, '', 2, 2)));
        self::assertSame(['S28', 'S27'], $this->codes($repository->search($game, 'set', 2, 2)));
        self::assertSame([], $repository->search($game, 'set', 25, 30));
    }

    public function test_transition_to_queued_succeeds_once_from_listed(): void
    {
        $repository = $this->setRepository();
        $set = $this->saved('MAMO', 'Magnificent Mavens');
        $at = new \DateTimeImmutable('2026-03-01 08:00:00+00:00');

        self::assertTrue($repository->transitionToQueued($set->id(), false, $at));
        self::assertFalse($repository->transitionToQueued($set->id(), false, new \DateTimeImmutable('2026-03-01 09:00:00+00:00')));
        $this->forgetLoadedSets();
        $queued = $repository->get($set->id());
        self::assertSame(SetStatus::Queued, $queued->status());
        self::assertEquals($at, $queued->statusChangedAt());
    }

    public function test_transition_to_queued_keeps_a_loaded_set_consistent(): void
    {
        $repository = $this->setRepository();
        $set = $this->saved('MAMO', 'Magnificent Mavens');
        $loaded = $repository->get($set->id());
        $at = new \DateTimeImmutable('2026-03-01 08:00:00+00:00');

        self::assertTrue($repository->transitionToQueued($set->id(), false, $at));

        self::assertSame(SetStatus::Queued, $repository->get($set->id())->status());
        self::assertEquals($at, $repository->get($set->id())->statusChangedAt());
        // A later save of the already loaded set must not overwrite the queued status.
        $loaded->updateListing('Renamed', null, 12, 'Renamed');
        $repository->save($loaded);
        $this->forgetLoadedSets();
        self::assertSame(SetStatus::Queued, $repository->get($set->id())->status());
        self::assertEquals($at, $repository->get($set->id())->statusChangedAt());
        self::assertSame('Renamed', $repository->get($set->id())->name());
    }

    public function test_requeue_for_current_numbering_queues_once_only_a_ready_set_merged_by_the_old_numbering(): void
    {
        $repository = $this->setRepository();
        $at = new \DateTimeImmutable('2026-03-02 08:00:00+00:00');
        $ready = static function (Set $set, int $numbering): Set {
            $set->markSyncing(new \DateTimeImmutable('2026-01-01 00:00:00+00:00'));
            $set->markReady(new \DateTimeImmutable('2026-01-01 00:00:00+00:00'));
            new \ReflectionProperty(Set::class, 'contentNumbering')->setValue($set, $numbering);

            return $set;
        };
        $old = $ready($this->newSet('OLD', 'Old numbering'), 1);
        $current = $ready($this->newSet('CUR', 'Current numbering'), Set::CONTENT_NUMBERING);
        $listed = $this->newSet('LST', 'Listed');
        $failed = $this->newSet('FLD', 'Failed');
        $failed->markSyncing(new \DateTimeImmutable('2026-01-01 00:00:00+00:00'));
        $failed->markFailed(SyncError::SourceEmpty, new \DateTimeImmutable('2026-01-01 00:00:00+00:00'));
        foreach ([$old, $current, $listed, $failed] as $set) {
            $repository->save($set);
        }
        $this->forgetLoadedSets();

        self::assertTrue($repository->requeueForCurrentNumbering($old->id(), $at));
        self::assertFalse($repository->requeueForCurrentNumbering($old->id(), $at), 'a second caller finds it queued');
        self::assertFalse($repository->requeueForCurrentNumbering($current->id(), $at));
        self::assertFalse($repository->requeueForCurrentNumbering($listed->id(), $at));
        self::assertFalse($repository->requeueForCurrentNumbering($failed->id(), $at));
        self::assertFalse($repository->requeueForCurrentNumbering(SetId::generate(), $at));
        $this->forgetLoadedSets();
        self::assertSame(SetStatus::Queued, $repository->get($old->id())->status());
        self::assertEquals($at, $repository->get($old->id())->statusChangedAt());
        self::assertSame(SetStatus::Ready, $repository->get($current->id())->status());
        self::assertSame(SetStatus::Listed, $repository->get($listed->id())->status());
        self::assertSame(SetStatus::Failed, $repository->get($failed->id())->status());
    }

    public function test_transition_to_unknown_set_is_refused(): void
    {
        self::assertFalse($this->setRepository()->transitionToQueued(SetId::generate(), true, new \DateTimeImmutable('2026-03-01 08:00:00+00:00')));
    }

    public function test_transition_from_failed_is_allowed_and_from_ready_queued_or_syncing_only_when_forced(): void
    {
        $repository = $this->setRepository();
        $at = new \DateTimeImmutable('2026-03-02 08:00:00+00:00');

        $failed = $this->saved('FAIL', 'Failed set');
        $failed->markQueued(new \DateTimeImmutable('2026-01-01 00:00:00+00:00'));
        $failed->markSyncing(new \DateTimeImmutable('2026-01-01 00:00:00+00:00'));
        $failed->markFailed(SyncError::SourceEmpty, new \DateTimeImmutable('2026-01-01 00:00:00+00:00'));
        $repository->save($failed);

        $ready = $this->saved('RDY', 'Ready set');
        $ready->markQueued(new \DateTimeImmutable('2026-01-01 00:00:00+00:00'));
        $ready->markSyncing(new \DateTimeImmutable('2026-01-01 00:00:00+00:00'));
        $ready->markReady(new \DateTimeImmutable('2026-03-01 10:00:00+00:00'));
        $repository->save($ready);

        $syncing = $this->saved('SYNC', 'Syncing set');
        $syncing->markSyncing(new \DateTimeImmutable('2026-01-01 00:00:00+00:00'));
        $repository->save($syncing);

        $queued = $this->saved('QUE', 'Queued set');
        $repository->transitionToQueued($queued->id(), false, new \DateTimeImmutable('2026-01-01 00:00:00+00:00'));
        $this->forgetLoadedSets();

        self::assertTrue($repository->transitionToQueued($failed->id(), false, $at));
        self::assertFalse($repository->transitionToQueued($ready->id(), false, $at));
        self::assertFalse($repository->transitionToQueued($syncing->id(), false, $at));
        self::assertFalse($repository->transitionToQueued($queued->id(), false, $at));
        self::assertSame(SetStatus::Ready, $repository->get($ready->id())->status());
        self::assertSame(SetStatus::Syncing, $repository->get($syncing->id())->status());

        // Forced (an administrator): from any status, so that a set stuck in queued or syncing can be recovered.
        self::assertTrue($repository->transitionToQueued($ready->id(), true, $at));
        self::assertTrue($repository->transitionToQueued($syncing->id(), true, $at));
        self::assertTrue($repository->transitionToQueued($queued->id(), true, $at));
        $this->forgetLoadedSets();
        foreach ([$ready, $syncing, $queued] as $set) {
            self::assertSame(SetStatus::Queued, $repository->get($set->id())->status());
            self::assertEquals($at, $repository->get($set->id())->statusChangedAt());
        }
    }

    public function test_requeue_if_due_moves_due_sets_once_and_leaves_the_others(): void
    {
        $repository = $this->setRepository();
        $staleBefore = new \DateTimeImmutable('2026-03-10 00:00:00+00:00');
        $stuckBefore = new \DateTimeImmutable('2026-03-17 01:00:00+00:00');
        $old = new \DateTimeImmutable('2026-03-17 00:59:59+00:00');
        $recent = new \DateTimeImmutable('2026-03-17 01:00:00+00:00');
        $now = new \DateTimeImmutable('2026-03-17 04:30:00+00:00');

        $listed = $this->saved('LST', 'Listed');
        $failed = $this->saved('FAI', 'Failed');
        $failed->markSyncing($recent);
        $failed->markFailed(SyncError::SourceUnavailable, $recent);
        $staleReady = $this->saved('STALE', 'Stale ready');
        $staleReady->markSyncing($old);
        $staleReady->markReady(new \DateTimeImmutable('2026-03-09 23:59:59+00:00'));
        $freshReady = $this->saved('FRESH', 'Fresh ready');
        $freshReady->markSyncing($old);
        $freshReady->markReady($staleBefore);
        $stuckQueued = $this->saved('SQUE', 'Stuck queued');
        $stuckQueued->markQueued($old);
        $recentQueued = $this->saved('RQUE', 'Recent queued');
        $recentQueued->markQueued($recent);
        $stuckSyncing = $this->saved('SSYN', 'Stuck syncing');
        $stuckSyncing->markSyncing($old);
        $recentSyncing = $this->saved('RSYN', 'Recent syncing');
        $recentSyncing->markSyncing($recent);
        foreach ([$failed, $staleReady, $freshReady, $stuckQueued, $recentQueued, $stuckSyncing, $recentSyncing] as $set) {
            $repository->save($set);
        }
        $this->forgetLoadedSets();

        foreach ([$failed, $staleReady, $stuckQueued, $stuckSyncing] as $set) {
            self::assertTrue($repository->requeueIfDue($set->id(), $staleBefore, $stuckBefore, $now), $set->code());
            self::assertFalse($repository->requeueIfDue($set->id(), $staleBefore, $stuckBefore, $now), $set->code().' twice');
        }
        foreach ([$listed, $freshReady, $recentQueued, $recentSyncing] as $set) {
            self::assertFalse($repository->requeueIfDue($set->id(), $staleBefore, $stuckBefore, $now), $set->code());
        }
        self::assertFalse($repository->requeueIfDue(SetId::generate(), $staleBefore, $stuckBefore, $now));
        $this->forgetLoadedSets();

        foreach ([$failed, $staleReady, $stuckQueued, $stuckSyncing] as $set) {
            self::assertSame(SetStatus::Queued, $repository->get($set->id())->status(), $set->code());
            self::assertEquals($now, $repository->get($set->id())->statusChangedAt(), $set->code());
        }
        self::assertSame(SetStatus::Listed, $repository->get($listed->id())->status());
        self::assertSame(SetStatus::Ready, $repository->get($freshReady->id())->status());
        self::assertSame(SetStatus::Queued, $repository->get($recentQueued->id())->status());
        self::assertEquals($recent, $repository->get($recentQueued->id())->statusChangedAt());
        self::assertSame(SetStatus::Syncing, $repository->get($recentSyncing->id())->status());
    }

    public function test_a_set_failed_with_an_empty_source_is_due_again_only_a_week_later(): void
    {
        $repository = $this->setRepository();
        $staleBefore = new \DateTimeImmutable('2026-03-10 00:00:00+00:00');
        $stuckBefore = new \DateTimeImmutable('2026-03-17 01:00:00+00:00');
        $now = new \DateTimeImmutable('2026-03-17 04:30:00+00:00');

        $recent = $this->saved('RECENT', 'Recently empty');
        $recent->markSyncing($staleBefore);
        $recent->markFailed(SyncError::SourceEmpty, $staleBefore);
        $old = $this->saved('OLD', 'Long ago empty');
        $old->markSyncing($staleBefore);
        $old->markFailed(SyncError::SourceEmpty, new \DateTimeImmutable('2026-03-09 23:59:59+00:00'));
        foreach ([$recent, $old] as $set) {
            $repository->save($set);
            $this->demandRepository()->add('0199aaaa-bbbb-7ccc-8ddd-eeeeffff0001', $set->id());
        }
        $this->forgetLoadedSets();

        self::assertSame(['OLD'], $this->codes($repository->trackedSetsToRefresh($staleBefore, $stuckBefore)));
        self::assertFalse($repository->requeueIfDue($recent->id(), $staleBefore, $stuckBefore, $now));
        self::assertTrue($repository->requeueIfDue($old->id(), $staleBefore, $stuckBefore, $now));
        self::assertTrue($repository->transitionToQueued($recent->id(), true, $now), 'forced: no delay');
    }

    public function test_add_inserts_a_set_once_and_never_fails_on_a_known_code(): void
    {
        $repository = $this->setRepository();
        $first = $this->newSet('RACE', 'First writer', '2024-05-01');
        $second = $this->newSet('RACE', 'Second writer');

        self::assertTrue($repository->add($first));
        self::assertFalse($repository->add($second), 'the code is already there: nothing inserted, nothing thrown');
        $this->forgetLoadedSets();

        $stored = $repository->findByCode(GameCode::fromString('yugioh'), 'RACE');
        self::assertNotNull($stored);
        self::assertTrue($stored->id()->equals($first->id()));
        self::assertSame('First writer', $stored->name());
        self::assertSame('2024-05-01', $stored->releaseDate()?->format('Y-m-d'));
        self::assertCount(1, $repository->search(GameCode::fromString('yugioh'), 'RACE', 10));
        self::assertTrue($repository->add($this->newSet('RACE', 'Another game', null, 'magic')), 'the code is scoped to the game');
    }

    public function test_requeue_if_due_keeps_a_loaded_set_consistent(): void
    {
        $repository = $this->setRepository();
        $set = $this->saved('SSYN', 'Stuck syncing');
        $set->markSyncing(new \DateTimeImmutable('2026-03-16 00:00:00+00:00'));
        $repository->save($set);
        $loaded = $repository->get($set->id());
        $now = new \DateTimeImmutable('2026-03-17 04:30:00+00:00');

        self::assertTrue($repository->requeueIfDue($set->id(), new \DateTimeImmutable('2026-03-10 00:00:00+00:00'), new \DateTimeImmutable('2026-03-17 01:30:00+00:00'), $now));

        self::assertSame(SetStatus::Queued, $repository->get($set->id())->status());
        $loaded->updateListing('Renamed', null, 12, 'Renamed');
        $repository->save($loaded);
        $this->forgetLoadedSets();
        $stored = $repository->get($set->id());
        self::assertSame(SetStatus::Queued, $stored->status());
        self::assertEquals($now, $stored->statusChangedAt());
        self::assertSame('Renamed', $stored->name());
    }

    public function test_fail_if_syncing_moves_a_syncing_set_to_failed(): void
    {
        $repository = $this->setRepository();
        $set = $this->saved('SYNC', 'Syncing set');
        $set->markSyncing(new \DateTimeImmutable('2026-01-01 00:00:00+00:00'));
        $repository->save($set);
        $loaded = $repository->get($set->id());
        $at = new \DateTimeImmutable('2026-03-01 08:00:00+00:00');

        $repository->failIfSyncing($set->id(), SyncError::SourceUnavailable, $at);

        $current = $repository->get($set->id());
        self::assertSame(SetStatus::Failed, $current->status());
        self::assertSame(SyncError::SourceUnavailable, $current->syncError());
        self::assertEquals($at, $current->statusChangedAt());
        // A later save of the already loaded set must not bring the syncing status back.
        $loaded->updateListing('Renamed', null, 12, 'Renamed');
        $repository->save($loaded);
        $this->forgetLoadedSets();
        $stored = $repository->get($set->id());
        self::assertSame(SetStatus::Failed, $stored->status());
        self::assertSame(SyncError::SourceUnavailable, $stored->syncError());
        self::assertEquals($at, $stored->statusChangedAt());
        self::assertSame('Renamed', $stored->name());
    }

    public function test_fail_if_syncing_changes_nothing_in_any_other_status(): void
    {
        $repository = $this->setRepository();
        $listed = $this->saved('LST', 'Listed set');
        $queued = $this->saved('QUE', 'Queued set');
        $repository->transitionToQueued($queued->id(), false, new \DateTimeImmutable('2026-01-01 00:00:00+00:00'));
        $ready = $this->saved('RDY', 'Ready set');
        $ready->markSyncing(new \DateTimeImmutable('2026-01-01 00:00:00+00:00'));
        $ready->markReady(new \DateTimeImmutable('2026-03-01 10:00:00+00:00'));
        $repository->save($ready);
        $failed = $this->saved('FAI', 'Failed set');
        $failed->markSyncing(new \DateTimeImmutable('2026-01-01 00:00:00+00:00'));
        $failed->markFailed(SyncError::SourceEmpty, new \DateTimeImmutable('2026-01-01 00:00:00+00:00'));
        $repository->save($failed);
        $this->forgetLoadedSets();

        $at = new \DateTimeImmutable('2026-04-01 00:00:00+00:00');
        foreach ([$listed, $queued, $ready, $failed] as $set) {
            $repository->failIfSyncing($set->id(), SyncError::SourceUnavailable, $at);
        }
        $repository->failIfSyncing(SetId::generate(), SyncError::SourceUnavailable, $at);
        $this->forgetLoadedSets();

        self::assertSame(SetStatus::Listed, $repository->get($listed->id())->status());
        self::assertSame(SetStatus::Queued, $repository->get($queued->id())->status());
        self::assertSame(SetStatus::Ready, $repository->get($ready->id())->status());
        self::assertNull($repository->get($ready->id())->syncError());
        self::assertEquals(new \DateTimeImmutable('2026-03-01 10:00:00+00:00'), $repository->get($ready->id())->statusChangedAt());
        self::assertSame(SetStatus::Failed, $repository->get($failed->id())->status());
        self::assertSame(SyncError::SourceEmpty, $repository->get($failed->id())->syncError());
    }

    public function test_tracked_sets_to_refresh_includes_demanded_or_enabled_failed_stale_or_stuck_and_excludes_untracked(): void
    {
        $repository = $this->setRepository();
        $before = new \DateTimeImmutable('2026-03-10 00:00:00+00:00');
        $stuckBefore = new \DateTimeImmutable('2026-03-17 01:00:00+00:00');
        $stale = new \DateTimeImmutable('2026-03-01 00:00:00+00:00');
        $fresh = new \DateTimeImmutable('2026-03-15 00:00:00+00:00');
        $old = new \DateTimeImmutable('2026-03-17 00:59:59+00:00');
        $recent = new \DateTimeImmutable('2026-03-17 01:00:00+00:00');

        $make = function (string $code, string $state, ?\DateTimeImmutable $at = null) use ($repository): Set {
            $set = $this->newSet($code, 'Set '.$code);
            if ('failed' === $state) {
                $set->markSyncing(new \DateTimeImmutable('2026-01-01 00:00:00+00:00'));
                $set->markFailed(SyncError::SourceUnavailable, new \DateTimeImmutable('2026-01-01 00:00:00+00:00'));
            } elseif ('ready' === $state) {
                $set->markSyncing(new \DateTimeImmutable('2026-01-01 00:00:00+00:00'));
                $set->markReady($at ?? new \DateTimeImmutable());
            } elseif ('queued' === $state) {
                $set->markQueued($at ?? new \DateTimeImmutable());
            } elseif ('syncing' === $state) {
                $set->markSyncing($at ?? new \DateTimeImmutable());
            }
            $repository->save($set);

            return $set;
        };

        $demandedFailed = $make('DFAIL', 'failed');
        $demandedStale = $make('DSTALE', 'ready', $stale);
        $enabledFailed = $make('EFAIL', 'failed');
        $enabledFailed->enable(true);
        $repository->save($enabledFailed);
        $enabledStale = $make('ESTALE', 'ready', $stale);
        $enabledStale->enable(true);
        $repository->save($enabledStale);
        $demandedFresh = $make('DFRESH', 'ready', $fresh);
        $demandedListed = $make('DLIST', 'listed');
        $demandedStuckQueued = $make('DSQUE', 'queued', $old);
        $demandedRecentQueued = $make('DRQUE', 'queued', $recent);
        $enabledStuckSyncing = $make('ESSYN', 'syncing', $old);
        $enabledStuckSyncing->enable(true);
        $repository->save($enabledStuckSyncing);
        $demandedRecentSyncing = $make('DRSYN', 'syncing', $recent);
        $untrackedFailed = $make('UFAIL', 'failed');
        $untrackedStale = $make('USTALE', 'ready', $stale);
        $untrackedStuck = $make('USQUE', 'queued', $old);

        foreach ([$demandedFailed, $demandedStale, $demandedFresh, $demandedListed, $demandedStuckQueued, $demandedRecentQueued, $demandedRecentSyncing] as $set) {
            $this->demandRepository()->add('0199aaaa-bbbb-7ccc-8ddd-eeeeffff0001', $set->id());
        }
        $this->forgetLoadedSets();

        $codes = $this->codes($repository->trackedSetsToRefresh($before, $stuckBefore));
        sort($codes);

        self::assertSame(['DFAIL', 'DSQUE', 'DSTALE', 'EFAIL', 'ESSYN', 'ESTALE'], $codes);
        self::assertNotContains($untrackedFailed->code(), $codes);
        self::assertNotContains($untrackedStale->code(), $codes);
        self::assertNotContains($untrackedStuck->code(), $codes);
    }

    public function test_tracked_ready_set_ids_lists_only_followed_ready_sets(): void
    {
        $repository = $this->setRepository();
        $make = function (string $code, bool $ready) use ($repository): Set {
            $set = $this->newSet($code, 'Set '.$code);
            if ($ready) {
                $set->markSyncing(new \DateTimeImmutable('2026-01-01 00:00:00+00:00'));
                $set->markReady(new \DateTimeImmutable('2026-01-01 00:00:00+00:00'));
            }
            $repository->save($set);

            return $set;
        };
        $demandedReady = $make('DRDY', true);
        $enabledReady = $make('ERDY', true);
        $enabledReady->enable(true);
        $repository->save($enabledReady);
        $demandedListed = $make('DLST', false);
        $untrackedReady = $make('URDY', true);
        foreach ([$demandedReady, $demandedListed] as $set) {
            $this->demandRepository()->add('0199aaaa-bbbb-7ccc-8ddd-eeeeffff0001', $set->id());
            $this->demandRepository()->add('0199aaaa-bbbb-7ccc-8ddd-eeeeffff0002', $set->id());
        }
        $this->forgetLoadedSets();

        $ids = array_map(static fn (SetId $id): string => $id->toString(), $repository->trackedReadySetIds());
        sort($ids);
        $expected = [$demandedReady->id()->toString(), $enabledReady->id()->toString()];
        sort($expected);

        self::assertSame($expected, $ids);
        self::assertNotContains($untrackedReady->id()->toString(), $ids);
    }

    /**
     * @param list<array{set: Set, followers: int}> $rows
     *
     * @return list<string>
     */
    private function adminCodes(array $rows): array
    {
        return array_map(static fn (array $row): string => $row['set']->code(), $rows);
    }

    public function test_admin_list_without_query_gives_followed_or_enabled_sets_newest_first_with_followers(): void
    {
        $repository = $this->setRepository();
        $old = $this->saved('OLD', 'Old', '2020-01-01');
        $new = $this->saved('NEW', 'New', '2024-01-01');
        $undated = $this->saved('UND', 'Undated', null);
        $enabled = $this->saved('ENA', 'Enabled', '2022-01-01');
        $enabled->enable(true);
        $repository->save($enabled);
        $this->saved('NOBODY', 'Nobody follows', '2025-01-01');
        $otherGame = $this->newSet('OTHER', 'Other game', '2025-01-01', 'magic');
        $repository->save($otherGame);
        foreach (['0199aaaa-bbbb-7ccc-8ddd-eeeeffff0001', '0199aaaa-bbbb-7ccc-8ddd-eeeeffff0002'] as $user) {
            $this->demandRepository()->add($user, $new->id());
        }
        $this->demandRepository()->add('0199aaaa-bbbb-7ccc-8ddd-eeeeffff0001', $old->id());
        $this->demandRepository()->add('0199aaaa-bbbb-7ccc-8ddd-eeeeffff0001', $undated->id());
        $this->demandRepository()->add('0199aaaa-bbbb-7ccc-8ddd-eeeeffff0001', $otherGame->id());
        $this->forgetLoadedSets();

        $rows = $repository->adminList(GameCode::fromString('yugioh'), '', 50);

        self::assertSame(['NEW', 'ENA', 'OLD', 'UND'], $this->adminCodes($rows));
        self::assertSame([2, 0, 1, 1], array_column($rows, 'followers'));
    }

    public function test_admin_list_with_query_searches_code_or_name_in_every_status_ignoring_case(): void
    {
        $repository = $this->setRepository();
        $this->saved('MAMO', 'Magnificent Mavens', '2024-02-02');
        $this->saved('XYZ', 'Super MAMMOTH', '2023-01-01');
        $this->saved('OLD', 'Unrelated', '2020-01-01');
        $this->forgetLoadedSets();

        $found = $repository->adminList(GameCode::fromString('yugioh'), 'mam', 50);

        self::assertSame(['MAMO', 'XYZ'], $this->adminCodes($found));
        self::assertSame([0, 0], array_column($found, 'followers'));
        self::assertSame(['MAMO'], $this->adminCodes($repository->adminList(GameCode::fromString('yugioh'), 'MAMO', 50)));
        self::assertSame([], $repository->adminList(GameCode::fromString('magic'), 'mam', 50));
    }

    public function test_admin_list_query_treats_wildcards_as_text_and_respects_the_limit(): void
    {
        $repository = $this->setRepository();
        $this->saved('MAMO', 'Magnificent Mavens', '2024-02-02');
        $this->saved('PCT', '100% Real', '2020-01-01');
        for ($i = 1; $i <= 3; ++$i) {
            $this->saved('S'.$i, 'Set '.$i, \sprintf('2021-01-%02d', $i));
        }

        self::assertSame([], $repository->adminList(GameCode::fromString('yugioh'), '%%', 50));
        self::assertSame([], $repository->adminList(GameCode::fromString('yugioh'), '__', 50));
        self::assertSame(['PCT'], $this->adminCodes($repository->adminList(GameCode::fromString('yugioh'), '0% r', 50)));
        self::assertSame(['S3', 'S2'], $this->adminCodes($repository->adminList(GameCode::fromString('yugioh'), 'set', 2)));
    }
}

<?php

declare(strict_types=1);

namespace App\Tests\Unit\Catalog\Application;

use App\Catalog\Application\Command\SyncRegionalCodes;
use App\Catalog\Application\Command\SyncRegionalCodesHandler;
use App\Catalog\Application\Command\SyncRegionalCodesResult;
use App\Catalog\Application\Command\SyncSetContent;
use App\Catalog\Domain\Card;
use App\Catalog\Domain\CardId;
use App\Catalog\Domain\Exception\CatalogSourceUnavailable;
use App\Catalog\Domain\GameCode;
use App\Catalog\Domain\LocalizedNames;
use App\Catalog\Domain\Port\RegionalSetCodes;
use App\Catalog\Domain\RegionalCodes;
use App\Catalog\Domain\RegionalNumbering;
use App\Catalog\Domain\Set;
use App\Catalog\Domain\SetId;
use App\Catalog\Domain\SetOrigin;
use App\Catalog\Domain\SetStatus;
use App\Catalog\Domain\SyncError;
use App\Catalog\Infrastructure\Game\TaggedGameRegistry;
use App\Tests\Catalog\DetachedSetRepository;
use App\Tests\Catalog\FakeGameModule;
use App\Tests\Catalog\InMemory\InMemoryCardRepository;
use App\Tests\Catalog\InMemory\InMemoryRegionalNumberingRepository;
use App\Tests\Catalog\ScriptedRegionalCodeSource;
use App\Tests\Catalog\SpyCatalogLogger;
use App\Tests\Shared\FrozenClock;
use App\Tests\Shared\SpyAsyncCommandBus;
use PHPUnit\Framework\TestCase;

final class SyncRegionalCodesHandlerTest extends TestCase
{
    private DetachedSetRepository $sets;
    private InMemoryRegionalNumberingRepository $numberings;
    private ScriptedRegionalCodeSource $source;
    private SpyCatalogLogger $logger;
    private SpyAsyncCommandBus $bus;
    private InMemoryCardRepository $cards;
    private SyncRegionalCodesHandler $handler;

    protected function setUp(): void
    {
        $this->sets = new DetachedSetRepository();
        $this->numberings = new InMemoryRegionalNumberingRepository();
        $this->source = new ScriptedRegionalCodeSource();
        $this->logger = new SpyCatalogLogger();
        $registry = new TaggedGameRegistry([
            new FakeGameModule(regionalCodes: $this->source),
            new FakeGameModule('magic', 'Magic'),
        ]);
        $this->bus = new SpyAsyncCommandBus();
        $this->cards = new InMemoryCardRepository();
        $this->handler = new SyncRegionalCodesHandler($registry, $this->sets, $this->numberings, $this->cards, $this->logger, $this->bus, new FrozenClock('2026-06-01 00:00:00'));
    }

    private function seed(string $code, string $name, string $game = 'yugioh'): Set
    {
        $set = Set::list(SetId::generate(), GameCode::fromString($game), $code, $name, null, 10, $name, new \DateTimeImmutable('2026-01-01 00:00:00+00:00'));
        $this->sets->seed($set);

        return $set;
    }

    /**
     * @param array<string, string>                $codes
     * @param array<string, array<string, string>> $numbering
     */
    private static function found(array $codes, array $numbering = []): RegionalSetCodes
    {
        return new RegionalSetCodes(RegionalCodes::fromArray($codes), RegionalNumbering::fromArray($numbering));
    }

    public function test_a_set_added_on_demand_is_neither_asked_nor_changed(): void
    {
        $added = Set::addOnDemand(SetId::generate(), GameCode::fromString('yugioh'), SetOrigin::Yugipedia, 'SK2', 'SK2', 'JP', 'Structure Deck: Kaiba Volume 2', null, 57, 'Set Card Lists:Structure Deck: Kaiba Volume 2 (OCG-JP)', new \DateTimeImmutable('2026-01-01 00:00:00+00:00'));
        $this->sets->seed($added);
        $this->seed('LOB', 'Legend of Blue Eyes White Dragon');
        $this->source->found = ['SK2' => self::found(['fr' => 'XYZ'])];

        ($this->handler)(new SyncRegionalCodes('yugioh'));

        self::assertSame([['LOB' => 'Legend of Blue Eyes White Dragon']], $this->source->asked);
        self::assertTrue($this->sets->get($added->id())->regionalCodes()->isEmpty());
    }

    public function test_stores_the_codes_differing_from_the_set_code_and_the_numbering(): void
    {
        $lob = $this->seed('LOB', 'Legend of Blue Eyes White Dragon');
        $mamo = $this->seed('MAMO', 'Magnificent Mavens');
        $this->seed('M10', 'Magic 2010', 'magic');
        $this->source->found = [
            'LOB' => self::found(['fr' => 'LDD', 'de' => 'LOB'], ['LDD-F' => ['002' => '004']]),
            'MAMO' => self::found(['fr' => 'MAMO']),
        ];

        $result = ($this->handler)(new SyncRegionalCodes('yugioh'));

        self::assertEquals(new SyncRegionalCodesResult(found: 2, withCodes: 1, changed: 1, notFound: 0, unmatched: 0, resynchronised: 0), $result);
        self::assertSame([['LOB' => 'Legend of Blue Eyes White Dragon', 'MAMO' => 'Magnificent Mavens']], $this->source->asked, 'only the sets of the game, in one call');
        self::assertSame(['fr' => 'LDD'], $this->sets->get($lob->id())->regionalCodes()->toArray());
        self::assertTrue($this->sets->get($mamo->id())->regionalCodes()->isEmpty());
        self::assertSame('004', $this->numberings->of($lob->id())->numberFor('LDD-F', '002'));
    }

    public function test_a_second_run_with_the_same_answer_writes_nothing(): void
    {
        $this->seed('LOB', 'Legend of Blue Eyes White Dragon');
        $this->source->found = ['LOB' => self::found(['fr' => 'LDD'], ['LDD-F' => ['002' => '004']])];
        ($this->handler)(new SyncRegionalCodes('yugioh'));
        $saved = \count($this->sets->saved);
        $numberingSaves = $this->numberings->saves;

        $result = ($this->handler)(new SyncRegionalCodes('yugioh'));

        self::assertSame(0, $result->changed);
        self::assertSame(1, $result->withCodes);
        self::assertCount($saved, $this->sets->saved);
        self::assertSame($numberingSaves, $this->numberings->saves);
    }

    public function test_a_set_the_source_does_not_find_is_logged_and_keeps_its_codes(): void
    {
        $sdk = $this->seed('SDK', 'Starter Deck: Kaiba');
        $this->source->found = ['SDK' => self::found(['fr' => 'DDK'])];
        ($this->handler)(new SyncRegionalCodes('yugioh'));
        $this->source->found = [];
        $this->seed('TKN3', 'Token Pack 3');

        $result = ($this->handler)(new SyncRegionalCodes('yugioh'));

        self::assertSame(2, $result->notFound);
        self::assertSame(['fr' => 'DDK'], $this->sets->get($sdk->id())->regionalCodes()->toArray(), 'a miss of the source erases nothing');
        self::assertContains(
            ['level' => 'info', 'message' => 'Catalog set {code} "{name}" not found by the regional code source, skipped', 'context' => ['game' => 'yugioh', 'code' => 'TKN3', 'name' => 'Token Pack 3']],
            $this->logger->entries,
        );
    }

    public function test_codes_and_numbering_removed_at_the_source_are_removed(): void
    {
        $sdy = $this->seed('SDY', 'Starter Deck: Yugi');
        $this->source->found = ['SDY' => self::found(['fr' => 'DDY'], ['DDY-F' => ['001' => '001']])];
        ($this->handler)(new SyncRegionalCodes('yugioh'));
        $this->source->found = ['SDY' => self::found([])];

        $result = ($this->handler)(new SyncRegionalCodes('yugioh'));

        self::assertSame(1, $result->changed);
        self::assertTrue($this->sets->get($sdy->id())->regionalCodes()->isEmpty());
        self::assertTrue($this->numberings->of($sdy->id())->isEmpty());
    }

    public function test_regional_cards_without_counterpart_are_logged_and_counted(): void
    {
        $lob = $this->seed('LOB', 'Legend of Blue Eyes White Dragon');
        $this->source->found = ['LOB' => new RegionalSetCodes(
            RegionalCodes::fromArray(['fr' => 'LDD']),
            RegionalNumbering::fromArray(['LDD-F' => ['002' => '004']]),
            ['LDD-F' => ['LDD-F200 Carte Inconnue', 'LDD-F201 Autre Carte']],
        )];

        $result = ($this->handler)(new SyncRegionalCodes('yugioh'));

        self::assertSame(2, $result->unmatched);
        self::assertSame('004', $this->numberings->of($lob->id())->numberFor('LDD-F', '002'), 'the matched cards are stored all the same');
        self::assertContains(
            ['level' => 'warning', 'message' => 'Catalog set {code}: {count} regional cards of {prefix} without an English counterpart, left unmapped: {cards}', 'context' => ['game' => 'yugioh', 'code' => 'LOB', 'prefix' => 'LDD-F', 'count' => 2, 'cards' => 'LDD-F200 Carte Inconnue, LDD-F201 Autre Carte']],
            $this->logger->entries,
        );
    }

    public function test_a_ready_set_merged_by_the_old_numbering_is_synchronised_again_to_show_its_french_edition(): void
    {
        $old = $this->seedReady('LOB', 'Legend of Blue Eyes White Dragon', contentNumbering: 1);
        $current = $this->seedReady('SDK', 'Starter Deck: Kaiba', contentNumbering: 2);
        $plain = $this->seedReady('MAMO', 'Magnificent Mavens', contentNumbering: 1);
        $this->source->found = [
            'LOB' => self::found(['fr' => 'LDD'], ['LDD-F' => ['002' => '004']]),
            'SDK' => self::found(['fr' => 'DDK'], ['DDK-F' => ['002' => '003']]),
            'MAMO' => self::found([]),
        ];

        $result = ($this->handler)(new SyncRegionalCodes('yugioh'));

        self::assertSame(1, $result->resynchronised);
        self::assertEquals([new SyncSetContent($old->id()->toString())], $this->bus->dispatched, 'only the set with a French edition and an old content');
        self::assertSame(SetStatus::Queued, $this->sets->get($old->id())->status());
        self::assertSame(SetStatus::Ready, $this->sets->get($current->id())->status());
        self::assertSame(SetStatus::Ready, $this->sets->get($plain->id())->status());
    }

    public function test_a_set_already_queued_again_is_not_queued_twice(): void
    {
        $old = $this->seedReady('LOB', 'Legend of Blue Eyes White Dragon', contentNumbering: 1);
        $this->source->found = ['LOB' => self::found(['fr' => 'LDD'], ['LDD-F' => ['002' => '004']])];
        ($this->handler)(new SyncRegionalCodes('yugioh'));

        $result = ($this->handler)(new SyncRegionalCodes('yugioh'));

        self::assertSame(0, $result->resynchronised, 'queued, not ready: left to the run in progress');
        self::assertCount(1, $this->bus->dispatched);
        self::assertSame(SetStatus::Queued, $this->sets->get($old->id())->status());
    }

    public function test_french_entries_naming_a_number_without_card_are_logged_and_counted(): void
    {
        $sdk = $this->seedReady('SDK', 'Starter Deck: Kaiba', contentNumbering: 2);
        $this->seedReady('LOB', 'Legend of Blue Eyes White Dragon', contentNumbering: 1);
        foreach (['001', '002'] as $number) {
            $this->cards->save(Card::create(CardId::generate(), $sdk->id(), $number, LocalizedNames::fromArray(['en' => 'SDK '.$number]), [], $number));
        }
        $this->source->found = [
            'SDK' => self::found(['fr' => 'DDK'], ['DDK-F' => ['001' => '001', '002' => '002', '003' => '050', '004' => 'E100']]),
            // Merged by the old numbering: queued again, checked by a later run once its content is current.
            'LOB' => self::found(['fr' => 'LDD'], ['LDD-F' => ['001' => '999']]),
        ];

        $result = ($this->handler)(new SyncRegionalCodes('yugioh'));

        self::assertSame(2, $result->unmatched);
        self::assertContains(
            ['level' => 'warning', 'message' => 'Catalog set {code}: {count} French entries of {prefix} name a card number the set does not have, not shown: {entries}', 'context' => [
                'game' => 'yugioh',
                'code' => 'SDK',
                'prefix' => 'DDK-F',
                'count' => 2,
                'entries' => 'F003 → 050, F004 → E100',
            ]],
            $this->logger->entries,
        );
        self::assertSame(1, $result->resynchronised);
    }

    public function test_a_set_queued_by_a_concurrent_run_after_being_read_is_not_dispatched_again(): void
    {
        $old = $this->seedReady('LOB', 'Legend of Blue Eyes White Dragon', contentNumbering: 1);
        $queuedMeanwhile = clone $old;
        $queuedMeanwhile->markQueuedForCurrentNumbering(new \DateTimeImmutable('2026-05-31 23:59:00+00:00'));
        $this->sets->storedBeforeNextRequeue = $queuedMeanwhile;
        $this->source->found = ['LOB' => self::found(['fr' => 'LDD'], ['LDD-F' => ['002' => '004']])];

        $result = ($this->handler)(new SyncRegionalCodes('yugioh'));

        self::assertSame(0, $result->resynchronised);
        self::assertSame([], $this->bus->dispatched, 'the concurrent run has already dispatched it');
        self::assertEquals(new \DateTimeImmutable('2026-05-31 23:59:00+00:00'), $this->sets->get($old->id())->statusChangedAt());
    }

    public function test_listed_failed_and_on_demand_sets_are_never_queued_again(): void
    {
        $listed = $this->seed('LOB', 'Legend of Blue Eyes White Dragon');
        $failed = $this->seed('SDK', 'Starter Deck: Kaiba');
        $failed->markSyncing(new \DateTimeImmutable('2026-01-01 00:00:00+00:00'));
        $failed->markFailed(SyncError::SourceEmpty, new \DateTimeImmutable('2026-01-01 00:00:00+00:00'));
        new \ReflectionProperty(Set::class, 'contentNumbering')->setValue($failed, 1);
        $this->sets->seed($failed);
        $onDemand = Set::addOnDemand(SetId::generate(), GameCode::fromString('yugioh'), SetOrigin::Yugipedia, 'SDY', 'SDY', 'EU', 'Starter Deck: Yugi', null, 50, 'Set Card Lists:Starter Deck: Yugi (TCG-EN)', new \DateTimeImmutable('2026-01-01 00:00:00+00:00'));
        $onDemand->markSyncing(new \DateTimeImmutable('2026-01-01 00:00:00+00:00'));
        $onDemand->markReady(new \DateTimeImmutable('2026-01-01 00:00:00+00:00'));
        new \ReflectionProperty(Set::class, 'contentNumbering')->setValue($onDemand, 1);
        $this->sets->seed($onDemand);
        $this->source->found = [
            'LOB' => self::found(['fr' => 'LDD'], ['LDD-F' => ['002' => '004']]),
            'SDK' => self::found(['fr' => 'DDK'], ['DDK-F' => ['002' => '003']]),
            'SDY' => self::found(['fr' => 'DDY'], ['DDY-F' => ['002' => '003']]),
        ];

        $result = ($this->handler)(new SyncRegionalCodes('yugioh'));

        self::assertSame(0, $result->resynchronised);
        self::assertSame([], $this->bus->dispatched);
        self::assertSame(SetStatus::Listed, $this->sets->get($listed->id())->status());
        self::assertSame(SetStatus::Failed, $this->sets->get($failed->id())->status());
        self::assertSame(SetStatus::Ready, $this->sets->get($onDemand->id())->status());
    }

    private function seedReady(string $code, string $name, int $contentNumbering): Set
    {
        $set = $this->seed($code, $name);
        $set->markSyncing(new \DateTimeImmutable('2026-01-01 00:00:00+00:00'));
        $set->markReady(new \DateTimeImmutable('2026-01-01 00:00:00+00:00'));
        new \ReflectionProperty(Set::class, 'contentNumbering')->setValue($set, $contentNumbering);
        $this->sets->seed($set);

        return $set;
    }

    public function test_a_game_without_regional_codes_does_nothing(): void
    {
        $this->seed('M10', 'Magic 2010', 'magic');

        self::assertEquals(new SyncRegionalCodesResult(0, 0, 0, 0, 0, 0), ($this->handler)(new SyncRegionalCodes('magic')));
        self::assertSame([], $this->source->asked);
    }

    public function test_an_unavailable_source_fails_without_writing(): void
    {
        $this->seed('LOB', 'Legend of Blue Eyes White Dragon');
        $this->source->failure = new CatalogSourceUnavailable('down');

        try {
            ($this->handler)(new SyncRegionalCodes('yugioh'));
            self::fail('expected the source failure');
        } catch (CatalogSourceUnavailable) {
        }

        self::assertSame([], $this->sets->saved);
    }
}

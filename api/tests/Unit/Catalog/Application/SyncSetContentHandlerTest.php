<?php

declare(strict_types=1);

namespace App\Tests\Unit\Catalog\Application;

use App\Catalog\Application\Command\DownloadPrintingImages;
use App\Catalog\Application\Command\DownloadSetImages;
use App\Catalog\Application\Command\SyncSetContent;
use App\Catalog\Application\Command\SyncSetContentHandler;
use App\Catalog\Application\Query\PrintingView;
use App\Catalog\Domain\Card;
use App\Catalog\Domain\CardId;
use App\Catalog\Domain\Event\SetContentSynced;
use App\Catalog\Domain\Exception\CatalogSourceUnavailable;
use App\Catalog\Domain\Exception\InvalidSourceData;
use App\Catalog\Domain\Exception\SetNotFound;
use App\Catalog\Domain\Finish;
use App\Catalog\Domain\GameCode;
use App\Catalog\Domain\LocalizedNames;
use App\Catalog\Domain\Port\RarityRepository;
use App\Catalog\Domain\Port\SourceCard;
use App\Catalog\Domain\Port\SourcePrinting;
use App\Catalog\Domain\Printing;
use App\Catalog\Domain\PrintingId;
use App\Catalog\Domain\Rarity;
use App\Catalog\Domain\RarityCode;
use App\Catalog\Domain\Set;
use App\Catalog\Domain\SetId;
use App\Catalog\Domain\SetOrigin;
use App\Catalog\Domain\SetStatus;
use App\Catalog\Domain\SyncError;
use App\Catalog\Infrastructure\Game\TaggedGameRegistry;
use App\Catalog\Infrastructure\Game\YuGiOh\YuGiOhRules;
use App\Tests\Catalog\DetachedCardRepository;
use App\Tests\Catalog\DetachedSetRepository;
use App\Tests\Catalog\FakeCatalogSource;
use App\Tests\Catalog\FakeGameModule;
use App\Tests\Catalog\FakeOnDemandSetSource;
use App\Tests\Catalog\InMemory\InMemoryRarityRepository;
use App\Tests\Catalog\SpyCatalogLogger;
use App\Tests\Catalog\SpyPrintingHoldings;
use App\Tests\Catalog\SpyQuickEntryContents;
use App\Tests\Shared\FrozenClock;
use App\Tests\Shared\ImmediateTransactionalSession;
use App\Tests\Shared\SpyAsyncCommandBus;
use App\Tests\Shared\SpyEventPublisher;
use PHPUnit\Framework\TestCase;

final class SyncSetContentHandlerTest extends TestCase
{
    private DetachedSetRepository $sets;
    private DetachedCardRepository $cards;
    private InMemoryRarityRepository $rarities;
    private FakeCatalogSource $source;
    private SpyAsyncCommandBus $bus;
    private FrozenClock $clock;
    private ImmediateTransactionalSession $transaction;
    private SpyCatalogLogger $logger;
    private SpyEventPublisher $events;
    private SpyQuickEntryContents $quickEntryContents;
    private SpyPrintingHoldings $holdings;
    private YuGiOhRules $rules;
    private FakeOnDemandSetSource $onDemand;
    private SyncSetContentHandler $handler;

    protected function setUp(): void
    {
        $this->sets = new DetachedSetRepository();
        $this->rarities = new InMemoryRarityRepository();
        $this->cards = new DetachedCardRepository($this->sets, $this->rarities);
        $this->source = new FakeCatalogSource();
        $this->bus = new SpyAsyncCommandBus();
        $this->clock = new FrozenClock('2026-12-19 10:00:00');
        $this->transaction = new ImmediateTransactionalSession();
        $this->logger = new SpyCatalogLogger();
        $this->events = new SpyEventPublisher();
        $this->quickEntryContents = new SpyQuickEntryContents();
        $this->holdings = new SpyPrintingHoldings();
        $this->rules = new YuGiOhRules();
        $this->onDemand = new FakeOnDemandSetSource();
        $this->handler = new SyncSetContentHandler(
            new TaggedGameRegistry([new FakeGameModule(rules: $this->rules, source: $this->source)]),
            $this->sets,
            $this->cards,
            $this->rarities,
            $this->transaction,
            $this->bus,
            $this->clock,
            $this->logger,
            $this->events,
            $this->quickEntryContents,
            $this->holdings,
            $this->onDemand,
        );
    }

    public function test_a_set_added_on_demand_is_loaded_from_its_own_source_never_the_game_one(): void
    {
        $reference = 'Set Card Lists:Structure Deck: Kaiba Volume 2 (OCG-JP)';
        $set = Set::addOnDemand(SetId::generate(), GameCode::fromString('yugioh'), SetOrigin::Yugipedia, 'SK2', 'SK2', 'JP', 'Structure Deck: Kaiba Volume 2', null, 57, $reference, new \DateTimeImmutable('2026-01-01 00:00:00+00:00'));
        $set->markQueued(new \DateTimeImmutable('2026-01-01 00:00:00+00:00'));
        $this->sets->seed($set);
        // The game's source must not be asked: it would answer this.
        $this->source->cards[$reference] = [$this->sourceCard('001', ['en' => 'Wrong'], ['Common'])];
        $this->onDemand->cards[$reference] = [$this->sourceCard('014', ['en' => 'Lord of D.', 'fr' => 'Seigneur des D'], ['Common'], id: 'Lord of D.')];

        ($this->handler)(new SyncSetContent($set->id()->toString()));

        self::assertSame(SetStatus::Ready, $this->sets->get($set->id())->status());
        $cards = $this->cards->ofSet($set->id());
        self::assertCount(1, $cards);
        self::assertSame(['014', 'Lord of D.', 'Lord of D.'], [$cards[0]->number(), $cards[0]->names()->get('en'), $cards[0]->sourceCardId()]);
    }

    public function test_a_token_inserted_first_in_a_pack_added_on_demand_leaves_every_other_token_its_card_and_printings(): void
    {
        $reference = 'Set Card Lists:Token Pack Version 1.0 (TCG-EN)';
        $set = Set::addOnDemand(SetId::generate(), GameCode::fromString('yugioh'), SetOrigin::Yugipedia, 'TKN3', 'TKN3', 'EN', 'Token Pack Version 1.0', null, 2, $reference, new \DateTimeImmutable('2026-01-01 00:00:00+00:00'));
        $set->markQueued(new \DateTimeImmutable('2026-01-01 00:00:00+00:00'));
        $this->sets->seed($set);
        $token = fn (string $number, string $what): SourceCard => $this->sourceCard($number, ['en' => 'Token ('.$what.')'], ['Common'], id: 'Token (card)|'.$what);
        $this->onDemand->cards[$reference] = [$token('001', 'Grinder Token'), $token('002', 'Skyblaster Token')];
        ($this->handler)(new SyncSetContent($set->id()->toString()));
        $before = $this->byName($this->cards->ofSet($set->id()));

        $this->onDemand->cards[$reference] = [$token('001', 'Lantern Token'), $token('002', 'Grinder Token'), $token('003', 'Skyblaster Token')];
        $stored = $this->sets->get($set->id());
        $stored->markQueued(new \DateTimeImmutable('2026-01-02 00:00:00+00:00'));
        $this->sets->save($stored);
        ($this->handler)(new SyncSetContent($set->id()->toString()));

        $after = $this->byName($this->cards->ofSet($set->id()));
        self::assertSame(['002', '003'], [$after['Token (Grinder Token)']['number'], $after['Token (Skyblaster Token)']['number']]);
        foreach (['Token (Grinder Token)', 'Token (Skyblaster Token)'] as $name) {
            self::assertSame([$before[$name]['card'], $before[$name]['printing']], [$after[$name]['card'], $after[$name]['printing']], $name.': its copies stay on it');
        }
        self::assertSame('001', $after['Token (Lantern Token)']['number']);
    }

    /**
     * @param list<Card> $cards
     *
     * @return array<string, array{number: string, card: string, printing: string}>
     */
    private function byName(array $cards): array
    {
        $byName = [];
        foreach ($cards as $card) {
            $byName[(string) $card->names()->get('en')] = ['number' => $card->number(), 'card' => $card->id()->toString(), 'printing' => $card->printings()[0]->id()->toString()];
        }

        return $byName;
    }

    public function test_a_set_added_on_demand_whose_source_is_gone_fails_as_unavailable(): void
    {
        $set = Set::addOnDemand(SetId::generate(), GameCode::fromString('magic'), SetOrigin::Yugipedia, 'SK2', 'SK2', 'JP', 'Structure Deck: Kaiba Volume 2', null, 57, 'ref', new \DateTimeImmutable('2026-01-01 00:00:00+00:00'));
        $set->markQueued(new \DateTimeImmutable('2026-01-01 00:00:00+00:00'));
        $this->sets->seed($set);
        $handler = new SyncSetContentHandler(
            new TaggedGameRegistry([new FakeGameModule(code: 'magic', rules: $this->rules, source: $this->source)]),
            $this->sets, $this->cards, $this->rarities, $this->transaction, $this->bus, $this->clock, $this->logger, $this->events, $this->quickEntryContents, $this->holdings, $this->onDemand,
        );

        $handler(new SyncSetContent($set->id()->toString()));

        self::assertSame(SetStatus::Failed, $this->sets->get($set->id())->status());
        self::assertSame(SyncError::SourceUnavailable, $this->sets->get($set->id())->syncError());
    }

    public function test_the_quick_entry_content_is_forgotten_once_the_content_is_merged(): void
    {
        $set = $this->queuedSet('LOB', 'Legend of Blue Eyes White Dragon');
        $this->source->cards['Legend of Blue Eyes White Dragon'] = [$this->sourceCard('001', ['en' => 'Card'], ['Rare'])];

        ($this->handler)(new SyncSetContent($set->id()->toString()));

        self::assertSame([$set->id()->toString()], $this->quickEntryContents->forgotten);
    }

    public function test_the_quick_entry_content_is_kept_when_nothing_was_merged(): void
    {
        $set = $this->queuedSet('LOB', 'Legend of Blue Eyes White Dragon');
        $this->source->cards['Legend of Blue Eyes White Dragon'] = [];

        ($this->handler)(new SyncSetContent($set->id()->toString()));

        self::assertSame([], $this->quickEntryContents->forgotten);
    }

    public function test_sync_content_creates_cards_and_printings_then_ready_and_queues_images(): void
    {
        $set = $this->queuedSet('LOB', 'Legend of Blue Eyes White Dragon');
        $this->source->cards['Legend of Blue Eyes White Dragon'] = [
            $this->sourceCard('001', ['en' => 'Blue-Eyes White Dragon', 'fr' => 'Dragon Blanc aux Yeux Bleus'], ['Ultra Rare'], id: '89631139', attributes: ['family' => 'monster', 'tags' => ['normal']]),
            $this->sourceCard('002', ['en' => 'Hitotsu-Me Giant'], ['Secret Rare', 'Common']),
        ];

        ($this->handler)(new SyncSetContent($set->id()->toString()));

        self::assertSame([['Legend of Blue Eyes White Dragon', 'LOB']], $this->source->fetched);

        $cards = $this->cards->ofSet($set->id());
        self::assertCount(2, $cards);
        [$first, $second] = $cards;
        self::assertSame('001', $first->number());
        self::assertTrue($first->setId()->equals($set->id()));
        self::assertSame(['en' => 'Blue-Eyes White Dragon', 'fr' => 'Dragon Blanc aux Yeux Bleus'], $first->names()->toArray());
        self::assertSame(['family' => 'monster', 'tags' => ['normal']], $first->attributes());
        self::assertSame('89631139', $first->sourceCardId());
        self::assertNull($first->imageKey());
        self::assertSame(['UR:normal'], self::printings($first));
        self::assertSame('002', $second->number());
        self::assertSame(['C:normal', 'SCR:normal'], self::printings($second), 'sorted by rarity order');

        $stored = $this->sets->get($set->id());
        self::assertSame(SetStatus::Ready, $stored->status());
        self::assertEquals($this->clock->now(), $stored->contentSyncedAt());
        self::assertNull($stored->syncError());
        self::assertSame([SetStatus::Syncing, SetStatus::Ready], self::statuses($this->sets->saved));
        self::assertEquals([new DownloadSetImages($set->id()->toString()), new DownloadPrintingImages($set->id()->toString())], $this->bus->dispatched);

        self::assertEquals($this->rules->rarities(), $this->rarities->ofGame(GameCode::fromString('yugioh')));
        self::assertSame(['catalog.set_content.'.$set->id()->toString()], $this->transaction->locks, 'the merge is one transaction, serialized per set');
    }

    public function test_resync_keeps_existing_printings_adds_new_ones_and_updates_names(): void
    {
        $set = $this->queuedSet('LOB', 'Legend of Blue Eyes White Dragon');
        $existing = Card::create(CardId::generate(), $set->id(), '001', LocalizedNames::fromArray(['en' => 'Old name', 'de' => 'Alter Name']), ['family' => 'spell', 'tags' => []], '89631139');
        $rare = $existing->addPrinting(RarityCode::fromString('R'), Finish::Normal);
        $existing->attachImage('yugioh/LOB/001.jpg');
        $kept = Card::create(CardId::generate(), $set->id(), '099', LocalizedNames::fromArray(['en' => 'Not in the source any more']), [], '1');
        $kept->addPrinting(RarityCode::fromString('C'), Finish::Normal);
        $this->cards->seed($existing);
        $this->cards->seed($kept);
        $this->source->cards['Legend of Blue Eyes White Dragon'] = [
            $this->sourceCard('001', ['en' => 'Blue-Eyes White Dragon', 'fr' => 'Dragon Blanc aux Yeux Bleus'], ['Super Rare'], id: '89631139', attributes: ['family' => 'monster', 'tags' => ['normal']]),
        ];

        ($this->handler)(new SyncSetContent($set->id()->toString()));

        $cards = $this->cards->ofSet($set->id());
        self::assertCount(2, $cards, 'nothing is deleted');
        [$card, $other] = $cards;
        self::assertTrue($card->id()->equals($existing->id()), 'the same card is updated');
        self::assertSame(['en' => 'Blue-Eyes White Dragon', 'fr' => 'Dragon Blanc aux Yeux Bleus'], $card->names()->toArray());
        self::assertSame(['family' => 'monster', 'tags' => ['normal']], $card->attributes());
        self::assertSame('yugioh/LOB/001.jpg', $card->imageKey(), 'the stored image is kept');
        self::assertSame(['R:normal', 'SR:normal'], self::printings($card));
        self::assertNotNull($rare);
        self::assertTrue($card->printings()[0]->id()->equals($rare->id()), 'the existing printing keeps its identity');
        self::assertSame('099', $other->number());
        self::assertSame(['C:normal'], self::printings($other));
        self::assertSame(SetStatus::Ready, $this->sets->get($set->id())->status());
    }

    public function test_the_cardmarket_id_of_the_source_is_stored_updated_and_never_erased_by_null(): void
    {
        $set = $this->queuedSet('LOB', 'Legend of Blue Eyes White Dragon');
        $ref = 'Legend of Blue Eyes White Dragon';

        $this->source->cards[$ref] = [$this->sourceCard('001', ['en' => 'Card'], ['Rare'], cardmarketId: 4242)];
        ($this->handler)(new SyncSetContent($set->id()->toString()));
        self::assertSame(4242, $this->cards->ofSet($set->id())[0]->cardmarketId());

        $this->source->cards[$ref] = [$this->sourceCard('001', ['en' => 'Card'], ['Rare'], cardmarketId: 777)];
        ($this->handler)(new SyncSetContent($set->id()->toString()));
        self::assertSame(777, $this->cards->ofSet($set->id())[0]->cardmarketId());

        $this->source->cards[$ref] = [$this->sourceCard('001', ['en' => 'Card'], ['Rare'])];
        ($this->handler)(new SyncSetContent($set->id()->toString()));
        self::assertSame(777, $this->cards->ofSet($set->id())[0]->cardmarketId(), 'a missing id does not erase a known one');
    }

    public function test_the_source_card_id_follows_the_source_when_it_changes(): void
    {
        $set = $this->queuedSet('LOB', 'Legend of Blue Eyes White Dragon');
        $ref = 'Legend of Blue Eyes White Dragon';

        $this->source->cards[$ref] = [$this->sourceCard('001', ['en' => 'Card'], ['Rare'], id: 'old-id')];
        ($this->handler)(new SyncSetContent($set->id()->toString()));
        self::assertSame('old-id', $this->cards->ofSet($set->id())[0]->sourceCardId());

        $this->source->cards[$ref] = [$this->sourceCard('001', ['en' => 'Card'], ['Rare'], id: 'new-id')];
        ($this->handler)(new SyncSetContent($set->id()->toString()));
        self::assertSame('new-id', $this->cards->ofSet($set->id())[0]->sourceCardId());
    }

    /**
     * WC4 before the European cards were kept apart: WC4-003 held Harpie's Feather Duster (WC4-E003), first by name.
     * Now 003 is Slate Warrior and E003 Harpie's Feather Duster: the stored card moves to E003 with its identifier, so
     * that what the collections hold of it stays Harpie's Feather Duster.
     */
    public function test_a_stored_card_whose_source_card_moved_to_a_new_number_moves_with_its_identifier(): void
    {
        $ref = 'Yu-Gi-Oh! World Championship Tournament 2004 promotional cards';
        $set = $this->queuedSet('WC4', $ref);
        $this->source->cards[$ref] = [
            $this->sourceCard('002', ['en' => 'Cipher Soldier'], ['Prismatic Secret Rare'], id: '79853073'),
            $this->sourceCard('003', ['en' => "Harpie's Feather Duster"], ['Prismatic Secret Rare'], id: '18144507'),
        ];
        ($this->handler)(new SyncSetContent($set->id()->toString()));
        $before = [];
        foreach ($this->cards->ofSet($set->id()) as $card) {
            $before[$card->number()] = $card->id()->toString();
        }

        $this->source->cards[$ref] = [
            $this->sourceCard('002', ['en' => 'Cipher Soldier'], ['Prismatic Secret Rare'], id: '79853073'),
            $this->sourceCard('003', ['en' => 'Slate Warrior'], ['Prismatic Secret Rare'], id: '78636495'),
            $this->sourceCard('E003', ['en' => "Harpie's Feather Duster"], ['Prismatic Secret Rare'], id: '18144507'),
        ];
        ($this->handler)(new SyncSetContent($set->id()->toString()));

        $after = [];
        foreach ($this->cards->ofSet($set->id()) as $card) {
            $after[$card->number()] = [$card->id()->toString(), $card->names()->get('en'), $card->sourceCardId()];
        }
        ksort($after);
        self::assertSame(['002', '003', 'E003'], array_keys($after));
        self::assertSame([$before['002'], 'Cipher Soldier', '79853073'], $after['002']);
        self::assertSame([$before['003'], "Harpie's Feather Duster", '18144507'], $after['E003'], 'same card, new number');
        self::assertNotSame($before['003'], $after['003'][0]);
        self::assertSame(['Slate Warrior', '78636495'], [$after['003'][1], $after['003'][2]]);
    }

    /**
     * LOB before the European numbers were skipped: LOB-E003 put Dark Magician on 003 and LOB-E005 Celtic Guardian
     * on 005. The source now gives 003 to Flame Swordsman, 005 to Dark Magician and 007 to Celtic Guardian: each stored
     * card follows its source card, chains and swaps included.
     */
    public function test_stored_cards_swapping_numbers_keep_their_identifiers(): void
    {
        $ref = 'Legend of Blue Eyes White Dragon';
        $set = $this->queuedSet('LOB', $ref);
        $this->source->cards[$ref] = [
            $this->sourceCard('003', ['en' => 'Dark Magician'], ['Ultra Rare'], id: 'dm'),
            $this->sourceCard('005', ['en' => 'Celtic Guardian'], ['Super Rare'], id: 'cg'),
            $this->sourceCard('009', ['en' => 'Kuriboh'], ['Common'], id: 'ku'),
        ];
        ($this->handler)(new SyncSetContent($set->id()->toString()));
        $before = [];
        foreach ($this->cards->ofSet($set->id()) as $card) {
            $before[$card->sourceCardId()] = $card->id()->toString();
        }

        $this->source->cards[$ref] = [
            $this->sourceCard('003', ['en' => 'Flame Swordsman'], ['Common'], id: 'fs'),
            $this->sourceCard('005', ['en' => 'Dark Magician'], ['Ultra Rare'], id: 'dm'),
            $this->sourceCard('007', ['en' => 'Celtic Guardian'], ['Super Rare'], id: 'cg'),
            $this->sourceCard('009', ['en' => 'Kuriboh'], ['Common'], id: 'ku'),
        ];
        ($this->handler)(new SyncSetContent($set->id()->toString()));

        $after = [];
        foreach ($this->cards->ofSet($set->id()) as $card) {
            $after[$card->number()] = [$card->sourceCardId(), $card->names()->get('en'), $card->id()->toString()];
        }
        ksort($after);
        self::assertSame(['003', '005', '007', '009'], array_map('strval', array_keys($after)));
        self::assertSame(['dm', 'Dark Magician', $before['dm']], $after['005']);
        self::assertSame(['cg', 'Celtic Guardian', $before['cg']], $after['007']);
        self::assertSame(['ku', 'Kuriboh', $before['ku']], $after['009']);
        self::assertSame(['fs', 'Flame Swordsman'], [$after['003'][0], $after['003'][1]]);
    }

    /**
     * LOB as the old numbering stored it: Celtic Guardian twice (005 from LOB-E005, 007), Dark Magician on 003. The
     * row already on Celtic Guardian's number stays, the other one's copies go onto it (rarity added when missing)
     * and it is removed; Dark Magician, no longer blocked, moves to 005; Flame Swordsman is new on 003.
     */
    public function test_a_duplicate_row_gives_its_copies_to_the_row_of_the_same_card_and_frees_its_number(): void
    {
        $ref = 'Legend of Blue Eyes White Dragon';
        $set = $this->queuedSet('LOB', $ref, ready: true);
        $dm = $this->stored($set, '003', 'dm', 'Dark Magician', ['UR']);
        $cgDuplicate = $this->stored($set, '005', 'cg', 'Celtic Guardian', ['SR', 'R']);
        $cg = $this->stored($set, '007', 'cg', 'Celtic Guardian', ['SR']);

        $this->source->cards[$ref] = [
            $this->sourceCard('003', ['en' => 'Flame Swordsman'], ['Super Rare'], id: 'fs'),
            $this->sourceCard('005', ['en' => 'Dark Magician'], ['Ultra Rare'], id: 'dm'),
            $this->sourceCard('007', ['en' => 'Celtic Guardian'], ['Super Rare'], id: 'cg'),
        ];
        ($this->handler)(new SyncSetContent($set->id()->toString()));

        $after = $this->storedByNumber($set);
        self::assertSame(['003', '005', '007'], array_keys($after));
        self::assertSame(['fs', 'Flame Swordsman'], [$after['003']->sourceCardId(), $after['003']->names()->get('en')]);
        self::assertTrue($after['005']->id()->equals($dm->id()), 'Dark Magician keeps its row');
        self::assertTrue($after['007']->id()->equals($cg->id()), 'the row on its own number is the one kept');
        self::assertNull($this->cards->find($cgDuplicate->id()), 'the duplicate row is gone');
        self::assertSame(['R:normal', 'SR:normal'], self::sortedPrintings($after['007']), 'the rarity only the duplicate had is kept');
        self::assertSame([
            ['from' => self::printingId($cgDuplicate, 'SR'), 'to' => self::printingId($cg, 'SR'), 'card' => $cg->id()->toString()],
            ['from' => self::printingId($cgDuplicate, 'R'), 'to' => self::printingId($after['007'], 'R'), 'card' => $cg->id()->toString()],
        ], $this->holdings->transfers);
    }

    public function test_a_swap_and_a_duplicate_keep_every_row_on_its_card(): void
    {
        $ref = 'Starter Deck: Yugi';
        $set = $this->queuedSet('SDY', $ref, ready: true);
        $a = $this->stored($set, '003', 'a', 'Card A', ['C']);
        $b = $this->stored($set, '005', 'b', 'Card B', ['C']);
        $bDuplicate = $this->stored($set, '006', 'b', 'Card B', ['C']);

        $this->source->cards[$ref] = [
            $this->sourceCard('003', ['en' => 'Card B'], ['Common'], id: 'b'),
            $this->sourceCard('005', ['en' => 'Card A'], ['Common'], id: 'a'),
        ];
        ($this->handler)(new SyncSetContent($set->id()->toString()));

        $after = $this->storedByNumber($set);
        self::assertSame(['003', '005'], array_keys($after));
        self::assertTrue($after['003']->id()->equals($b->id()));
        self::assertTrue($after['005']->id()->equals($a->id()));
        self::assertSame([['from' => self::printingId($bDuplicate, 'C'), 'to' => self::printingId($b, 'C'), 'card' => $b->id()->toString()]], $this->holdings->transfers);
        self::assertNull($this->cards->find($bDuplicate->id()));
    }

    /**
     * A row whose card the source no longer lists sits on the number another stored card moves to: nothing tells
     * where its copies belong. The set is left untouched and failed, with an error logged.
     */
    public function test_a_target_held_by_a_card_the_source_dropped_leaves_the_set_untouched(): void
    {
        $ref = 'Legend of Blue Eyes White Dragon';
        $set = $this->queuedSet('LOB', $ref, ready: true);
        $dm = $this->stored($set, '003', 'dm', 'Dark Magician', ['UR']);
        $gone = $this->stored($set, '005', 'gone', 'Dropped Card', ['C']);

        $this->source->cards[$ref] = [
            $this->sourceCard('003', ['en' => 'Flame Swordsman'], ['Super Rare'], id: 'fs'),
            $this->sourceCard('005', ['en' => 'Dark Magician'], ['Ultra Rare'], id: 'dm'),
        ];
        ($this->handler)(new SyncSetContent($set->id()->toString()));

        $after = $this->storedByNumber($set);
        self::assertSame(['003', '005'], array_keys($after));
        self::assertTrue($after['003']->id()->equals($dm->id()));
        self::assertSame('Dark Magician', $after['003']->names()->get('en'));
        self::assertTrue($after['005']->id()->equals($gone->id()));
        self::assertSame('Dropped Card', $after['005']->names()->get('en'));
        self::assertSame(SetStatus::Failed, $this->sets->get($set->id())->status());
        self::assertSame([], $this->holdings->transfers);
        self::assertContains('Catalog set content not merged: a stored card cannot be placed safely', array_column($this->logger->entries, 'message'));
    }

    public function test_a_row_whose_source_card_changed_on_the_same_number_follows_the_source_when_the_old_card_is_gone(): void
    {
        $ref = 'Legend of Blue Eyes White Dragon';
        $set = $this->queuedSet('LOB', $ref, ready: true);
        $old = $this->stored($set, '001', 'old-id', 'Card', ['R']);

        $this->source->cards[$ref] = [$this->sourceCard('001', ['en' => 'Card'], ['Rare'], id: 'new-id')];
        ($this->handler)(new SyncSetContent($set->id()->toString()));

        $after = $this->storedByNumber($set);
        self::assertTrue($after['001']->id()->equals($old->id()));
        self::assertSame('new-id', $after['001']->sourceCardId());
    }

    public function test_the_cardmarket_id_of_a_source_printing_is_stored_on_the_printing_and_others_inherit_the_card_one(): void
    {
        $set = $this->queuedSet('LOB', 'Legend of Blue Eyes White Dragon');
        $ref = 'Legend of Blue Eyes White Dragon';
        $rare = $this->rules->rarityCodeFor('Rare');
        self::assertNotNull($rare);

        $this->source->cards[$ref] = [new SourceCard('1', '001', ['en' => 'Card'], [], [
            new SourcePrinting($rare, Finish::Normal, 'Rare'),
            new SourcePrinting($rare, Finish::Pokeball, 'Rare', cardmarketId: 806408),
        ], 805390)];
        ($this->handler)(new SyncSetContent($set->id()->toString()));

        $card = $this->cards->ofSet($set->id())[0];
        self::assertSame([null, 806408], array_map(static fn (Printing $printing): ?int => $printing->cardmarketId(), $card->printings()));
        $views = array_map(PrintingView::fromDetails(...), $this->cards->printingDetails(array_map(static fn (Printing $printing): PrintingId => $printing->id(), $card->printings())));
        $byFinish = [];
        foreach ($views as $view) {
            $byFinish[$view->finish] = $view->cardmarketId;
        }
        self::assertSame(['normal' => 805390, 'pokeball' => 806408], $byFinish);

        // A later id follows the source, a missing one never erases it.
        $this->source->cards[$ref] = [new SourceCard('1', '001', ['en' => 'Card'], [], [
            new SourcePrinting($rare, Finish::Pokeball, 'Rare', cardmarketId: 806999),
        ])];
        ($this->handler)(new SyncSetContent($set->id()->toString()));
        self::assertSame(806999, $this->cards->ofSet($set->id())[0]->printings()[1]->cardmarketId());

        $this->source->cards[$ref] = [new SourceCard('1', '001', ['en' => 'Card'], [], [new SourcePrinting($rare, Finish::Pokeball, 'Rare')])];
        ($this->handler)(new SyncSetContent($set->id()->toString()));
        self::assertSame(806999, $this->cards->ofSet($set->id())[0]->printings()[1]->cardmarketId());
    }

    public function test_a_validated_name_survives_a_resync_and_the_other_names_follow_the_source(): void
    {
        $set = $this->queuedSet('LOB', 'LOB', ready: true);
        $existing = Card::create(CardId::generate(), $set->id(), '001', LocalizedNames::fromArray(['en' => 'Dark Magician', 'fr' => 'Magicien des Ténèbres']), [], '46986414');
        $existing->validateName('fr', 'Magicien Sombre');
        $this->cards->seed($existing);
        $this->source->cards['LOB'] = [
            $this->sourceCard('001', ['en' => 'Dark Magician (updated)', 'fr' => 'Magicien Noir', 'de' => 'Dunkler Magier'], ['Rare'], id: '46986414'),
        ];

        ($this->handler)(new SyncSetContent($set->id()->toString()));

        $card = $this->cards->ofSet($set->id())[0];
        self::assertSame(['en' => 'Dark Magician (updated)', 'fr' => 'Magicien Sombre', 'de' => 'Dunkler Magier'], $card->names()->toArray());
        self::assertSame(['fr' => 'Magicien Sombre'], $card->validatedNames());
    }

    public function test_resync_applies_mamo_rule_and_default_common(): void
    {
        $set = $this->queuedSet('MAMO', 'Magnificent Mavens');
        $this->source->cards['Magnificent Mavens'] = [
            $this->sourceCard('001', ['en' => 'Card 1'], ['Ultra Rare']),
            $this->sourceCard('019', ['en' => 'Card 19'], ['Ultra Rare']),
            $this->sourceCard('021', ['en' => 'Card 21'], ['Ultra Rare']),
            $this->sourceCard('050', ['en' => 'Card 50'], []),
        ];

        ($this->handler)(new SyncSetContent($set->id()->toString()));

        $printings = [];
        foreach ($this->cards->ofSet($set->id()) as $card) {
            $printings[$card->number()] = self::printings($card);
        }
        self::assertSame([
            '001' => ['UR:normal', 'EA:normal'],
            '019' => ['EA:normal'],
            '021' => ['UR:normal'],
            '050' => ['C:normal'],
        ], $printings);
    }

    public function test_a_card_with_a_rarity_and_a_card_without_get_their_own_printings(): void
    {
        $set = $this->queuedSet('LOB', 'LOB');
        $this->source->cards['LOB'] = [
            $this->sourceCard('002', ['en' => 'Without'], []),
            $this->sourceCard('001', ['en' => 'With'], ['Rare']),
        ];

        ($this->handler)(new SyncSetContent($set->id()->toString()));

        [$with, $without] = $this->cards->ofSet($set->id());
        self::assertSame(['R:normal'], self::printings($with));
        self::assertSame(['C:normal'], self::printings($without));
    }

    public function test_numeric_numbers_are_kept_as_strings_on_a_resync(): void
    {
        $set = $this->queuedSet('SDK', 'SDK');
        $this->source->cards['SDK'] = [$this->sourceCard('7', ['en' => 'Seven'], ['Rare'], id: '7'), $this->sourceCard('1000', ['en' => 'Thousand'], [], id: '1000')];

        ($this->handler)(new SyncSetContent($set->id()->toString()));
        $this->source->cards['SDK'] = [$this->sourceCard('7', ['en' => 'Seven again'], ['Super Rare'], id: '7')];
        ($this->handler)(new SyncSetContent($set->id()->toString()));

        $cards = $this->cards->ofSet($set->id());
        self::assertCount(2, $cards);
        self::assertSame(['7', '1000'], array_map(static fn (Card $card): string => $card->number(), $cards));
        self::assertSame('Seven again', $cards[0]->names()->get('en'));
        self::assertSame(['R:normal', 'SR:normal'], self::printings($cards[0]));
        self::assertSame(['C:normal'], self::printings($cards[1]));
    }

    public function test_the_finish_of_the_source_is_kept(): void
    {
        $set = $this->queuedSet('MAMO', 'Magnificent Mavens');
        $this->source->cards['Magnificent Mavens'] = [
            new SourceCard('1', '001', ['en' => 'Card 1'], [], [
                new SourcePrinting(RarityCode::fromString('UR'), Finish::Foil, 'Ultra Rare'),
                new SourcePrinting(RarityCode::fromString('UR'), Finish::Normal, 'Ultra Rare'),
            ]),
        ];

        ($this->handler)(new SyncSetContent($set->id()->toString()));

        [$card] = $this->cards->ofSet($set->id());
        self::assertSame(['UR:foil', 'UR:normal', 'EA:normal'], self::printings($card), 'a rarity added by the set rules is normal');
    }

    public function test_the_same_number_twice_in_the_source_is_one_card(): void
    {
        $set = $this->queuedSet('LOB', 'LOB');
        $this->source->cards['LOB'] = [
            $this->sourceCard('001', ['en' => 'First'], ['Rare'], id: '10'),
            $this->sourceCard('001', ['en' => 'Second'], ['Secret Rare', 'Rare'], id: '20'),
        ];

        ($this->handler)(new SyncSetContent($set->id()->toString()));

        $cards = $this->cards->ofSet($set->id());
        self::assertCount(1, $cards);
        self::assertSame('First', $cards[0]->names()->get('en'));
        self::assertSame('10', $cards[0]->sourceCardId());
        self::assertSame(['R:normal', 'SCR:normal'], self::printings($cards[0]));
    }

    public function test_unknown_rarity_is_created_on_the_fly(): void
    {
        $set = $this->queuedSet('LOB', 'LOB');
        $this->source->cards['LOB'] = [
            $this->sourceCard('001', ['en' => 'Shiny'], ['Mosaic Rare', 'Rare']),
            new SourceCard('2', '002', ['en' => 'Unlabelled'], [], [new SourcePrinting(RarityCode::fromString('X-odd'), Finish::Normal)]),
            new SourceCard('3', '003', ['en' => 'Same rarity, no label'], [], [new SourcePrinting(RarityCode::fromString('X-mosaic-rare'), Finish::Normal)]),
        ];

        ($this->handler)(new SyncSetContent($set->id()->toString()));

        $game = GameCode::fromString('yugioh');
        $byCode = [];
        foreach ($this->rarities->ofGame($game) as $rarity) {
            $byCode[$rarity->code->toString()] = $rarity;
        }
        self::assertCount(\count($this->rules->rarities()) + 2, $byCode);
        self::assertEquals(new Rarity($game, RarityCode::fromString('X-mosaic-rare'), 'Mosaic Rare', 'Mosaic Rare', 900, false, '', '', null), $byCode['X-mosaic-rare']);
        self::assertEquals(new Rarity($game, RarityCode::fromString('X-odd'), 'X-odd', 'X-odd', 900, false, '', '', null), $byCode['X-odd']);
        self::assertEquals(new Rarity($game, RarityCode::fromString('R'), 'Rare', 'Rare', 20, false, '^r$|^rare$', 'rare', 'r'), $byCode['R'], 'a known rarity keeps the values of the rules');

        [$shiny, $unlabelled, $third] = $this->cards->ofSet($set->id());
        self::assertSame(['X-mosaic-rare:normal'], self::printings($third));
        self::assertSame(['R:normal', 'X-mosaic-rare:normal'], self::printings($shiny));
        self::assertSame(['X-odd:normal'], self::printings($unlabelled));
    }

    public function test_unknown_rarities_with_long_source_names_fit_the_stored_bounds(): void
    {
        $set = $this->queuedSet('DT01', 'Duel Terminal 1');
        $veryLong = 'Ultra Rare '.str_repeat('Very Long ', 9).'Edition';
        $this->source->cards['Duel Terminal 1'] = [
            $this->sourceCard('001', ['en' => 'Card'], ['Duel Terminal Normal Parallel Rare', $veryLong]),
        ];

        ($this->handler)(new SyncSetContent($set->id()->toString()));

        $created = array_values(array_filter(
            $this->rarities->ofGame(GameCode::fromString('yugioh')),
            static fn (Rarity $rarity): bool => str_starts_with($rarity->code->toString(), 'X-'),
        ));
        self::assertCount(2, $created);
        foreach ($created as $rarity) {
            self::assertLessThanOrEqual(Rarity::LABEL_MAX_LENGTH, mb_strlen($rarity->label));
            self::assertLessThanOrEqual(Rarity::SHORT_LABEL_MAX_LENGTH, mb_strlen($rarity->shortLabel));
        }
        $labels = array_map(static fn (Rarity $rarity): string => $rarity->label, $created);
        self::assertContains('Duel Terminal Normal Parallel Rare', $labels);
        self::assertContains(mb_substr($veryLong, 0, 80), $labels);
        self::assertSame(SetStatus::Ready, $this->sets->get($set->id())->status());
    }

    public function test_an_unexpected_error_during_the_merge_marks_failed_then_is_rethrown(): void
    {
        $set = $this->queuedSet('LOB', 'LOB');
        $this->source->cards['LOB'] = [$this->sourceCard('001', ['en' => 'Card'], ['Rare'])];
        $crash = new \RuntimeException('value too long for type character varying(16)');
        $this->cards->failOnSave = $crash;

        try {
            ($this->handler)(new SyncSetContent($set->id()->toString()));
            self::fail('expected the error to be rethrown');
        } catch (\RuntimeException $e) {
            self::assertSame($crash, $e);
        }

        self::assertEquals([[$set->id()->toString(), SyncError::SourceUnavailable]], $this->sets->failedIfSyncing);
        $stored = $this->sets->get($set->id());
        self::assertSame(SetStatus::Failed, $stored->status());
        self::assertSame(SyncError::SourceUnavailable, $stored->syncError());
        self::assertSame([], $this->bus->dispatched);
        self::assertSame([['level' => 'error', 'message' => 'Catalog set content synchronisation crashed', 'context' => ['set' => $set->id()->toString(), 'code' => 'LOB']]], $this->logger->entries);
        self::assertSame([$crash], $this->logger->exceptions);
    }

    public function test_an_unexpected_error_while_refreshing_the_rarities_marks_failed(): void
    {
        $set = $this->queuedSet('LOB', 'LOB');
        $crash = new \LogicException('database gone');
        $rarities = new readonly class($crash) implements RarityRepository {
            public function __construct(private \Throwable $crash)
            {
            }

            public function upsertAll(GameCode $game, array $rarities): void
            {
                throw $this->crash;
            }

            public function ofGame(GameCode $game): array
            {
                return [];
            }
        };
        $handler = new SyncSetContentHandler(
            new TaggedGameRegistry([new FakeGameModule(rules: $this->rules, source: $this->source)]),
            $this->sets, $this->cards, $rarities, $this->transaction, $this->bus, $this->clock, $this->logger, $this->events, $this->quickEntryContents, $this->holdings,
        );

        try {
            $handler(new SyncSetContent($set->id()->toString()));
            self::fail('expected the error to be rethrown');
        } catch (\LogicException $e) {
            self::assertSame($crash, $e);
        }

        self::assertSame(SetStatus::Failed, $this->sets->get($set->id())->status());
        self::assertSame([], $this->source->fetched);
    }

    public function test_an_error_saving_the_ready_status_marks_failed(): void
    {
        $set = $this->queuedSet('LOB', 'LOB');
        $this->source->cards['LOB'] = [$this->sourceCard('001', ['en' => 'Card'], ['Rare'])];
        $this->sets->failNextSaveOf = new \RuntimeException('connection lost');
        $this->sets->failNextSaveStatus = SetStatus::Ready;

        try {
            ($this->handler)(new SyncSetContent($set->id()->toString()));
            self::fail('expected the error to be rethrown');
        } catch (\RuntimeException) {
        }

        self::assertSame(SetStatus::Failed, $this->sets->get($set->id())->status());
        self::assertCount(1, $this->cards->ofSet($set->id()), 'the merged content stays');
        self::assertSame([], $this->bus->dispatched);
    }

    public function test_source_unavailable_marks_failed_with_code_and_deletes_nothing(): void
    {
        $set = $this->queuedSet('LOB', 'LOB', ready: true);
        $card = Card::create(CardId::generate(), $set->id(), '001', LocalizedNames::fromArray(['en' => 'Kept']), [], '1');
        $card->addPrinting(RarityCode::fromString('R'), Finish::Normal);
        $this->cards->seed($card);
        $this->source->failure = new CatalogSourceUnavailable();

        ($this->handler)(new SyncSetContent($set->id()->toString()));

        $stored = $this->sets->get($set->id());
        self::assertSame(SetStatus::Failed, $stored->status());
        self::assertSame(SyncError::SourceUnavailable, $stored->syncError());
        self::assertSame([SetStatus::Syncing, SetStatus::Failed], self::statuses($this->sets->saved));
        $cards = $this->cards->ofSet($set->id());
        self::assertCount(1, $cards);
        self::assertSame('Kept', $cards[0]->names()->get('en'));
        self::assertSame(['R:normal'], self::printings($cards[0]));
        self::assertSame(0, $this->cards->saves);
        self::assertSame([], $this->bus->dispatched);
        self::assertSame([], $this->transaction->locks);
        self::assertSame([['level' => 'warning', 'message' => 'Catalog set content synchronisation failed', 'context' => ['set' => $set->id()->toString(), 'code' => 'LOB', 'error' => 'source_unavailable']]], $this->logger->entries);
    }

    public function test_invalid_data_marks_failed_invalid_source_data(): void
    {
        $set = $this->queuedSet('LOB', 'LOB');
        $this->source->failure = new InvalidSourceData();

        ($this->handler)(new SyncSetContent($set->id()->toString()));

        $stored = $this->sets->get($set->id());
        self::assertSame(SetStatus::Failed, $stored->status());
        self::assertSame(SyncError::InvalidSourceData, $stored->syncError());
        self::assertSame([], $this->bus->dispatched);
        self::assertSame('invalid_source_data', $this->logger->entries[0]['context']['error']);
    }

    public function test_a_card_number_unfit_for_storage_is_skipped_and_logged_and_the_others_are_kept(): void
    {
        $set = $this->queuedSet('LOB', 'LOB');
        $this->source->cards['LOB'] = [
            $this->sourceCard('001', ['en' => 'Kept'], ['Common']),
            $this->sourceCard('ABCDEFGHIJKLMNOPQ', ['en' => 'Seventeen characters'], ['Common']),
            $this->sourceCard('ABCDEFGHIJKLMNOP', ['en' => 'Sixteen characters'], ['Common']),
            $this->sourceCard('00/1', ['en' => 'Slash'], ['Common']),
            $this->sourceCard('', ['en' => 'Empty'], ['Common']),
        ];

        ($this->handler)(new SyncSetContent($set->id()->toString()));

        self::assertSame(['001', 'ABCDEFGHIJKLMNOP'], array_map(static fn (Card $card): string => $card->number(), $this->cards->ofSet($set->id())));
        self::assertSame(SetStatus::Ready, $this->sets->get($set->id())->status());
        self::assertSame(
            [
                ['level' => 'warning', 'message' => 'Catalog card number unfit for storage, card skipped', 'context' => ['set' => $set->id()->toString(), 'code' => 'LOB', 'number' => 'ABCDEFGHIJKLMNOPQ']],
                ['level' => 'warning', 'message' => 'Catalog card number unfit for storage, card skipped', 'context' => ['set' => $set->id()->toString(), 'code' => 'LOB', 'number' => '00/1']],
                ['level' => 'warning', 'message' => 'Catalog card number unfit for storage, card skipped', 'context' => ['set' => $set->id()->toString(), 'code' => 'LOB', 'number' => '']],
            ],
            $this->logger->warnings(),
        );
    }

    public function test_a_card_whose_source_id_is_too_long_is_skipped_and_logged_and_the_others_are_kept(): void
    {
        $set = $this->queuedSet('LOB', 'LOB');
        $this->source->cards['LOB'] = [
            $this->sourceCard('001', ['en' => 'Kept'], ['Common'], str_repeat('a', 64)),
            $this->sourceCard('002', ['en' => 'Too long'], ['Common'], str_repeat('b', 65)),
            $this->sourceCard('003', ['en' => 'Kept too'], ['Common'], '3'),
        ];

        ($this->handler)(new SyncSetContent($set->id()->toString()));

        self::assertSame(['001', '003'], array_map(static fn (Card $card): string => $card->number(), $this->cards->ofSet($set->id())));
        self::assertSame(SetStatus::Ready, $this->sets->get($set->id())->status());
        self::assertSame(
            [['level' => 'warning', 'message' => 'Catalog card source id unfit for storage, card skipped', 'context' => ['set' => $set->id()->toString(), 'code' => 'LOB', 'number' => '002']]],
            $this->logger->warnings(),
        );
    }

    public function test_collector_numbers_with_letters_and_symbols_are_stored(): void
    {
        $set = $this->queuedSet('LOB', 'LOB');
        $this->source->cards['LOB'] = [
            $this->sourceCard('123a', ['en' => 'Letter'], ['Common']),
            $this->sourceCard('7★', ['en' => 'Star'], ['Common']),
            $this->sourceCard('5†', ['en' => 'Dagger'], ['Common']),
            $this->sourceCard('CLB-662', ['en' => 'Hyphen'], ['Common']),
            $this->sourceCard('8☆', ['en' => 'White star'], ['Common']),
            $this->sourceCard('9‡', ['en' => 'Double dagger'], ['Common']),
            $this->sourceCard('4•', ['en' => 'Bullet'], ['Common']),
            $this->sourceCard('1 2', ['en' => 'Space'], ['Common']),
            $this->sourceCard('1/2', ['en' => 'Slash'], ['Common']),
            $this->sourceCard('1+2', ['en' => 'Plus'], ['Common']),
            $this->sourceCard('1<2', ['en' => 'Less than'], ['Common']),
        ];

        ($this->handler)(new SyncSetContent($set->id()->toString()));

        $numbers = array_map(static fn (Card $card): string => $card->number(), $this->cards->ofSet($set->id()));
        sort($numbers);
        self::assertSame(['123a', '4•', '5†', '7★', '8☆', '9‡', 'CLB-662'], $numbers);
        self::assertSame(['1 2', '1/2', '1+2', '1<2'], array_map(static fn (array $entry): string => (string) $entry['context']['number'], $this->logger->warnings()));
    }

    public function test_a_set_whose_every_card_number_is_unfit_is_source_empty(): void
    {
        $set = $this->queuedSet('LOB', 'LOB');
        $this->source->cards['LOB'] = [$this->sourceCard('ABCDEFGHIJKLMNOPQ', ['en' => 'Too long'], ['Common'])];

        ($this->handler)(new SyncSetContent($set->id()->toString()));

        self::assertSame(SyncError::SourceEmpty, $this->sets->get($set->id())->syncError());
        self::assertSame(0, $this->cards->saves);
    }

    public function test_status_changes_are_dated_by_the_clock(): void
    {
        $set = $this->queuedSet('LOB', 'LOB');

        ($this->handler)(new SyncSetContent($set->id()->toString()));

        self::assertEquals($this->clock->now(), $this->sets->saved[0]->statusChangedAt(), 'syncing');
        self::assertEquals($this->clock->now(), $this->sets->get($set->id())->statusChangedAt(), 'failed');
    }

    public function test_empty_set_marks_failed_source_empty(): void
    {
        $set = $this->queuedSet('LOB', 'LOB');

        ($this->handler)(new SyncSetContent($set->id()->toString()));

        $stored = $this->sets->get($set->id());
        self::assertSame(SetStatus::Failed, $stored->status());
        self::assertSame(SyncError::SourceEmpty, $stored->syncError());
        self::assertSame([], $this->bus->dispatched);
        self::assertSame(0, $this->cards->saves);
        self::assertSame('source_empty', $this->logger->entries[0]['context']['error']);
    }

    public function test_a_card_without_english_name_is_invalid_data_and_nothing_is_written(): void
    {
        $set = $this->queuedSet('LOB', 'LOB');
        $this->source->cards['LOB'] = [
            $this->sourceCard('001', ['en' => 'Fine'], ['Rare']),
            $this->sourceCard('002', ['fr' => 'Sans anglais'], ['Rare']),
        ];

        ($this->handler)(new SyncSetContent($set->id()->toString()));

        $stored = $this->sets->get($set->id());
        self::assertSame(SetStatus::Failed, $stored->status());
        self::assertSame(SyncError::InvalidSourceData, $stored->syncError());
        self::assertSame(0, $this->cards->saves);
        self::assertSame([], $this->bus->dispatched);
    }

    public function test_the_rarities_are_refreshed_even_when_the_source_fails(): void
    {
        $set = $this->queuedSet('LOB', 'LOB');
        $this->source->failure = new CatalogSourceUnavailable();

        ($this->handler)(new SyncSetContent($set->id()->toString()));

        self::assertCount(\count($this->rules->rarities()), $this->rarities->ofGame(GameCode::fromString('yugioh')));
    }

    public function test_a_redelivered_job_on_a_ready_set_synchronises_again(): void
    {
        $set = $this->queuedSet('LOB', 'LOB', ready: true);
        $this->source->cards['LOB'] = [$this->sourceCard('001', ['en' => 'Card'], ['Rare'])];

        ($this->handler)(new SyncSetContent($set->id()->toString()));

        self::assertSame(SetStatus::Ready, $this->sets->get($set->id())->status());
        self::assertCount(1, $this->cards->ofSet($set->id()));
    }

    public function test_a_successful_sync_publishes_set_content_synced_once(): void
    {
        $set = $this->queuedSet('LOB', 'LOB');
        $this->source->cards['LOB'] = [$this->sourceCard('001', ['en' => 'Card'], ['Rare'])];

        ($this->handler)(new SyncSetContent($set->id()->toString()));

        self::assertEquals([new SetContentSynced($set->id()->toString(), 'yugioh', $this->clock->now())], $this->events->published);
    }

    public function test_a_failed_sync_publishes_nothing(): void
    {
        $set = $this->queuedSet('LOB', 'LOB');
        $this->source->failure = new CatalogSourceUnavailable();

        ($this->handler)(new SyncSetContent($set->id()->toString()));

        self::assertSame([], $this->events->published);
    }

    public function test_unknown_set_is_refused(): void
    {
        $this->expectException(SetNotFound::class);

        ($this->handler)(new SyncSetContent(SetId::generate()->toString()));
    }

    private function queuedSet(string $code, string $sourceRef, bool $ready = false): Set
    {
        $set = Set::list(SetId::generate(), GameCode::fromString('yugioh'), $code, $code.' name', null, 10, $sourceRef, new \DateTimeImmutable('2026-01-01 00:00:00+00:00'));
        if ($ready) {
            $set->markSyncing(new \DateTimeImmutable('2026-01-01 00:00:00+00:00'));
            $set->markReady(new \DateTimeImmutable('2026-01-01'));
        } else {
            $set->markQueued(new \DateTimeImmutable('2026-01-01 00:00:00+00:00'));
        }
        $this->sets->seed($set);

        return $set;
    }

    /**
     * @param array<string, string> $names
     * @param list<string>          $rarities   source rarity names
     * @param array<string, mixed>  $attributes
     */
    private function sourceCard(string $number, array $names, array $rarities, string $id = '1', array $attributes = [], ?int $cardmarketId = null): SourceCard
    {
        $printings = [];
        foreach ($rarities as $rarity) {
            $code = $this->rules->rarityCodeFor($rarity);
            self::assertNotNull($code);
            $printings[] = new SourcePrinting($code, Finish::Normal, $rarity);
        }

        return new SourceCard($id, $number, $names, $attributes, $printings, $cardmarketId);
    }

    /** @return list<string> "<rarity>:<finish>" in stored order */
    private static function printings(Card $card): array
    {
        return array_map(static fn ($p): string => $p->rarity()->toString().':'.$p->finish()->value, $card->printings());
    }

    /**
     * @param list<Set> $sets
     *
     * @return list<SetStatus>
     */
    private static function statuses(array $sets): array
    {
        return array_map(static fn (Set $set): SetStatus => $set->status(), $sets);
    }

    /** @param list<string> $rarities rarity codes */
    private function stored(Set $set, string $number, string $sourceId, string $name, array $rarities): Card
    {
        $card = Card::create(CardId::generate(), $set->id(), $number, LocalizedNames::fromArray(['en' => $name]), [], $sourceId);
        foreach ($rarities as $rarity) {
            $card->addPrinting(RarityCode::fromString($rarity), Finish::Normal);
        }
        $this->cards->seed($card);

        return $card;
    }

    /** @return array<string, Card> */
    private function storedByNumber(Set $set): array
    {
        $cards = [];
        foreach ($this->cards->ofSet($set->id()) as $card) {
            $cards[$card->number()] = $card;
        }
        ksort($cards, \SORT_STRING);

        return $cards;
    }

    private static function printingId(Card $card, string $rarity): string
    {
        foreach ($card->printings() as $printing) {
            if ($printing->rarity()->toString() === $rarity) {
                return $printing->id()->toString();
            }
        }
        self::fail(\sprintf('No %s printing on %s.', $rarity, $card->number()));
    }

    /** @return list<string> */
    private static function sortedPrintings(Card $card): array
    {
        $printings = self::printings($card);
        sort($printings);

        return $printings;
    }
}

<?php

declare(strict_types=1);

namespace App\Tests\Integration\Catalog;

use App\Catalog\Application\Command\SyncSetContent;
use App\Catalog\Application\Command\SyncSetContentHandler;
use App\Catalog\Domain\Card;
use App\Catalog\Domain\GameCode;
use App\Catalog\Domain\Port\CardRepository;
use App\Catalog\Domain\Port\RarityRepository;
use App\Catalog\Domain\Port\SetRepository;
use App\Catalog\Domain\Set;
use App\Catalog\Domain\SetId;
use App\Catalog\Domain\SetStatus;
use App\Catalog\Infrastructure\Game\TaggedGameRegistry;
use App\Catalog\Infrastructure\Game\YuGiOh\YgoProDeckSource;
use App\Catalog\Infrastructure\Game\YuGiOh\YuGiOhRules;
use App\Collection\Application\Catalog\TransferHeldPrinting;
use App\Collection\Domain\Batch;
use App\Collection\Domain\BatchKind;
use App\Collection\Domain\Holding;
use App\Collection\Domain\HoldingId;
use App\Collection\Domain\Language;
use App\Collection\Infrastructure\Persistence\Doctrine\DoctrineBatchRepository;
use App\Collection\Infrastructure\Persistence\Doctrine\DoctrineHoldingRepository;
use App\Shared\Application\TransactionalSession;
use App\Shared\Domain\Clock;
use App\Tests\Catalog\FakeGameModule;
use App\Tests\Catalog\OldYgoProDeckNumbering;
use App\Tests\Catalog\SpyCatalogLogger;
use App\Tests\Catalog\SpyQuickEntryContents;
use App\Tests\Shared\SpyAsyncCommandBus;
use App\Tests\Shared\SpyEventPublisher;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * A database as the fix of the European numbers finds it: LOB, SDY, MRL, WC4 and SDD stored with the old numbering
 * (rebuilt from the YGOPRODeck responses recorded on 2026-12-30, tests/Fixtures/ygoprodeck/
 * cardinfo_early_european_sets.json), copies held on every row, both rows of a card stored twice included, and by a
 * second user on cards that keep their number (SDY-010, SDY-031, MRL-055). After
 * the synchronisation with the new numbering, every copy is still on the same physical card (same source card id,
 * rarity and language), in the same total quantity.
 */
final class OldNumberingHoldingsSurviveSyncTest extends KernelTestCase
{
    private const USER = '0194f2d0-0000-7000-8000-0000000000a1';
    private const OTHER = '0194f2d0-0000-7000-8000-0000000000a2';

    private const SETS = [
        'LOB' => 'Legend of Blue Eyes White Dragon',
        'SDY' => 'Starter Deck: Yugi',
        'MRL' => 'Magic Ruler',
        'WC4' => 'Yu-Gi-Oh! World Championship Tournament 2004 promotional cards',
        'SDD' => 'Yu-Gi-Oh! Worldwide Edition: Stairway to the Destined Duel promotional cards',
    ];

    /** Cards keeping their number: set, number, source card id, language, quantity. */
    private const UNMOVED = [
        ['SDY', '010', '40374923', Language::English, 1],
        ['SDY', '031', '17814387', Language::French, 1],
        ['MRL', '055', '67284908', Language::French, 1],
    ];

    public function test_every_copy_stays_on_its_card_through_the_new_numbering(): void
    {
        $container = self::getContainer();
        $doctrine = $container->get('doctrine');
        $sets = $container->get(SetRepository::class);
        $cards = $container->get(CardRepository::class);
        $transaction = $container->get(TransactionalSession::class);
        $clock = $container->get(Clock::class);
        $holdings = new DoctrineHoldingRepository($doctrine);
        $batches = new DoctrineBatchRepository($doctrine);

        $recorded = json_decode((string) file_get_contents(__DIR__.'/../../Fixtures/ygoprodeck/cardinfo_early_european_sets.json'), true, 512, \JSON_THROW_ON_ERROR);
        \assert(\is_array($recorded));

        $stored = [];
        foreach (self::SETS as $code => $name) {
            $set = Set::list(SetId::generate(), GameCode::fromString('yugioh'), $code, $name, null, 0, $name, new \DateTimeImmutable('2002-01-01 00:00:00+00:00'));
            $set->markSyncing(new \DateTimeImmutable('2026-12-01 00:00:00+00:00'));
            $set->markReady(new \DateTimeImmutable('2026-12-01 00:00:00+00:00'));
            $sets->save($set);
            \assert(\is_array($recorded[$code]) && \is_array($recorded[$code]['data']));
            /** @var list<array<mixed>> $data */
            $data = $recorded[$code]['data'];
            foreach (OldYgoProDeckNumbering::cards($data, $code, $set->id()) as $card) {
                $cards->save($card);
            }
            $stored[$code] = $set;
        }
        $lob = $cards->ofSet($stored['LOB']->id());
        self::assertSame('Dark Magician', $this->cardAt($cards, $stored['LOB'], '003')->names()->get('en'), 'precondition: the old numbering');
        self::assertLessThan(\count($lob), \count(array_unique(array_map(static fn (Card $card): string => $card->sourceCardId(), $lob))), 'precondition: cards stored twice');

        // One copy of the first printing of every stored row, duplicates included, and the other user's copies.
        $batch = Batch::open(self::USER, BatchKind::Adjustment, null, null, new \DateTimeImmutable('2026-12-01'));
        foreach ($stored as $set) {
            foreach ($cards->ofSet($set->id()) as $card) {
                $printing = $card->printings()[0];
                $holdings->save(new Holding(HoldingId::generate(), self::USER, $printing->id()->toString(), Language::French, $card->id()->toString(), $set->id()->toString(), 1, new \DateTimeImmutable('2026-12-01')));
                $batch->record($printing->id()->toString(), Language::French, 1, 1);
            }
        }
        $batches->add($batch);
        foreach (self::UNMOVED as [$code, $number, $sourceId, $language, $quantity]) {
            $card = $this->cardAt($cards, $stored[$code], $number);
            self::assertSame($sourceId, $card->sourceCardId(), \sprintf('%s-%s holds that card before', $code, $number));
            $holdings->save(new Holding(HoldingId::generate(), self::OTHER, $card->printings()[0]->id()->toString(), $language, $card->id()->toString(), $stored[$code]->id()->toString(), $quantity, new \DateTimeImmutable('2026-12-01')));
        }

        $before = $this->heldByPhysicalCard($cards, $holdings, $stored);
        self::assertNotEmpty($before);

        $client = new MockHttpClient(static function (string $method, string $url) use ($recorded): MockResponse {
            parse_str((string) parse_url($url, \PHP_URL_QUERY), $query);
            $code = array_search($query['cardset'] ?? null, self::SETS, true);
            if (false === $code || isset($query['language'])) {
                return new MockResponse((string) json_encode(['error' => 'No card matching your query was found in the database.']), ['http_code' => 400]);
            }

            return new MockResponse((string) json_encode($recorded[$code]));
        }, 'https://db.ygoprodeck.com/api/v7/');
        $source = new YgoProDeckSource($client, new ArrayAdapter(), new YuGiOhRules(), new NullLogger());
        $logger = new SpyCatalogLogger();
        $sync = new SyncSetContentHandler(
            new TaggedGameRegistry([new FakeGameModule(source: $source)]),
            $sets,
            $cards,
            $container->get(RarityRepository::class),
            $transaction,
            new SpyAsyncCommandBus(),
            $clock,
            $logger,
            new SpyEventPublisher(),
            new SpyQuickEntryContents(),
            new TransferHeldPrinting($holdings, $batches, $transaction, $clock),
        );
        foreach ($stored as $set) {
            $set->markQueued(new \DateTimeImmutable('2026-12-02 00:00:00+00:00'), true);
            $sets->save($set);
            $sync(new SyncSetContent($set->id()->toString()));
        }
        $doctrine->getManager()->clear();

        foreach ($stored as $code => $set) {
            self::assertSame(SetStatus::Ready, $sets->get($set->id())->status(), $code.' merged');
        }
        self::assertSame($before, $this->heldByPhysicalCard($cards, $holdings, $stored), 'every copy on the same card, rarity and language');

        // The new numbering is in place.
        self::assertSame('Flame Swordsman', $this->cardAt($cards, $stored['LOB'], '003')->names()->get('en'));
        self::assertSame('Dark Magician', $this->cardAt($cards, $stored['LOB'], '005')->names()->get('en'));
        self::assertCount(126, $cards->ofSet($stored['LOB']->id()));
        self::assertSame('Sinister Serpent', $this->cardAt($cards, $stored['WC4'], 'E002')->names()->get('en'));
        foreach (self::UNMOVED as [$code, $number, $sourceId]) {
            self::assertSame($sourceId, $this->cardAt($cards, $stored[$code], $number)->sourceCardId(), \sprintf('%s-%s keeps its card', $code, $number));
        }
        // The movements follow the copies: none points at a printing that is gone.
        $printings = [];
        foreach ($stored as $set) {
            foreach ($cards->ofSet($set->id()) as $card) {
                foreach ($card->printings() as $printing) {
                    $printings[$printing->id()->toString()] = true;
                }
            }
        }
        foreach ($batches->allOf(self::USER)[0]->movements() as $movement) {
            self::assertArrayHasKey($movement->printingId(), $printings);
        }
    }

    private function cardAt(CardRepository $cards, Set $set, string $number): Card
    {
        foreach ($cards->ofSet($set->id()) as $card) {
            if ($card->number() === $number) {
                return $card;
            }
        }
        self::fail(\sprintf('No card %s-%s.', $set->code(), $number));
    }

    /**
     * @param array<string, Set> $sets
     *
     * @return array<string, int> "user|set|source card id|rarity|language" => quantity
     */
    private function heldByPhysicalCard(CardRepository $cards, DoctrineHoldingRepository $holdings, array $sets): array
    {
        $result = [];
        foreach ($sets as $set) {
            $printings = [];
            foreach ($cards->ofSet($set->id()) as $card) {
                foreach ($card->printings() as $printing) {
                    $printings[$printing->id()->toString()] = [$card->sourceCardId(), $printing->rarity()->toString(), $card->id()->toString()];
                }
            }
            foreach ([self::USER, self::OTHER] as $user) {
                foreach ($holdings->ofSet($user, $set->id()->toString()) as $holding) {
                    self::assertArrayHasKey($holding->printingId(), $printings, 'a holding on a printing that exists');
                    [$sourceId, $rarity, $cardId] = $printings[$holding->printingId()];
                    self::assertSame($cardId, $holding->cardId(), 'the holding names the card of its printing');
                    $key = implode('|', [$user, $set->code(), $sourceId, $rarity, $holding->language()->value]);
                    $result[$key] = ($result[$key] ?? 0) + $holding->quantity();
                }
            }
        }
        ksort($result);

        return $result;
    }
}

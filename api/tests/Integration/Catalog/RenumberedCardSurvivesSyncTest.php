<?php

declare(strict_types=1);

namespace App\Tests\Integration\Catalog;

use App\Catalog\Application\Command\SyncSetContent;
use App\Catalog\Application\Command\SyncSetContentHandler;
use App\Catalog\Domain\Card;
use App\Catalog\Domain\CardId;
use App\Catalog\Domain\Finish;
use App\Catalog\Domain\GameCode;
use App\Catalog\Domain\LocalizedNames;
use App\Catalog\Domain\Port\CardRepository;
use App\Catalog\Domain\Port\RarityRepository;
use App\Catalog\Domain\Port\SetRepository;
use App\Catalog\Domain\Port\SourceCard;
use App\Catalog\Domain\Port\SourcePrinting;
use App\Catalog\Domain\RarityCode;
use App\Catalog\Domain\Set;
use App\Catalog\Domain\SetId;
use App\Catalog\Infrastructure\Game\TaggedGameRegistry;
use App\Shared\Application\TransactionalSession;
use App\Shared\Domain\Clock;
use App\Tests\Catalog\FakeCatalogSource;
use App\Tests\Catalog\FakeGameModule;
use App\Tests\Catalog\SpyCatalogLogger;
use App\Tests\Catalog\SpyPrintingHoldings;
use App\Tests\Catalog\SpyQuickEntryContents;
use App\Tests\Shared\SpyAsyncCommandBus;
use App\Tests\Shared\SpyEventPublisher;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * WC4-003 held the European card Harpie's Feather Duster; the source now gives 003 to Slate Warrior and the European
 * card the number E003. In the database, the stored card moves to E003 with its identifier (the unique set and
 * number constraint never sees two cards on 003) and a new card takes 003.
 */
final class RenumberedCardSurvivesSyncTest extends KernelTestCase
{
    public function test_a_stored_card_moves_to_its_new_number_with_its_identifier(): void
    {
        $container = self::getContainer();
        $sets = $container->get(SetRepository::class);
        $cards = $container->get(CardRepository::class);
        $clock = $container->get(Clock::class);

        $set = Set::list(SetId::generate(), GameCode::fromString('yugioh'), 'WC4X', 'WC4 test', null, 6, 'WC4 test', new \DateTimeImmutable('2026-01-01 00:00:00+00:00'));
        $set->markQueued(new \DateTimeImmutable('2026-01-01 00:00:00+00:00'));
        $sets->save($set);
        $harpie = Card::create(CardId::generate(), $set->id(), '003', LocalizedNames::fromArray(['en' => "Harpie's Feather Duster"]), [], '18144507');
        $harpie->addPrinting(RarityCode::fromString('PSCR'), Finish::Normal);
        $cards->save($harpie);

        $printing = [new SourcePrinting(RarityCode::fromString('PSCR'), Finish::Normal)];
        $source = new FakeCatalogSource();
        $source->cards['WC4 test'] = [
            new SourceCard('78636495', '003', ['en' => 'Slate Warrior'], [], $printing),
            new SourceCard('18144507', 'E003', ['en' => "Harpie's Feather Duster"], [], $printing),
        ];
        $sync = new SyncSetContentHandler(
            new TaggedGameRegistry([new FakeGameModule(source: $source)]),
            $sets,
            $cards,
            $container->get(RarityRepository::class),
            $container->get(TransactionalSession::class),
            new SpyAsyncCommandBus(),
            $clock,
            new SpyCatalogLogger(),
            new SpyEventPublisher(),
            new SpyQuickEntryContents(),
            new SpyPrintingHoldings(),
        );
        $sync(new SyncSetContent($set->id()->toString()));

        $container->get('doctrine')->getManager()->clear();
        $stored = $cards->find($harpie->id());
        self::assertNotNull($stored);
        self::assertSame('E003', $stored->number());
        self::assertSame("Harpie's Feather Duster", $stored->names()->get('en'));
        $byNumber = [];
        foreach ($cards->ofSet($set->id()) as $card) {
            $byNumber[$card->number()] = $card->names()->get('en');
        }
        ksort($byNumber);
        self::assertSame(['003' => 'Slate Warrior', 'E003' => "Harpie's Feather Duster"], $byNumber);
    }

    public function test_stored_cards_swapping_numbers_keep_their_identifiers(): void
    {
        $container = self::getContainer();
        $sets = $container->get(SetRepository::class);
        $cards = $container->get(CardRepository::class);

        $set = Set::list(SetId::generate(), GameCode::fromString('yugioh'), 'LOBX', 'LOB test', null, 3, 'LOB test', new \DateTimeImmutable('2026-01-01 00:00:00+00:00'));
        $set->markQueued(new \DateTimeImmutable('2026-01-01 00:00:00+00:00'));
        $sets->save($set);
        /** @var array<string, string> $ids source card id => card id */
        $ids = [];
        foreach ([['103', 'dm', 'Dark Magician'], ['105', 'cg', 'Celtic Guardian']] as [$number, $sourceId, $name]) {
            $card = Card::create(CardId::generate(), $set->id(), $number, LocalizedNames::fromArray(['en' => $name]), [], $sourceId);
            $card->addPrinting(RarityCode::fromString('C'), Finish::Normal);
            $cards->save($card);
            $ids[$sourceId] = $card->id()->toString();
        }

        $printing = [new SourcePrinting(RarityCode::fromString('C'), Finish::Normal)];
        $source = new FakeCatalogSource();
        $source->cards['LOB test'] = [
            new SourceCard('cg', '103', ['en' => 'Celtic Guardian'], [], $printing),
            new SourceCard('dm', '105', ['en' => 'Dark Magician'], [], $printing),
            new SourceCard('fs', '107', ['en' => 'Flame Swordsman'], [], $printing),
        ];
        (new SyncSetContentHandler(
            new TaggedGameRegistry([new FakeGameModule(source: $source)]),
            $sets,
            $cards,
            $container->get(RarityRepository::class),
            $container->get(TransactionalSession::class),
            new SpyAsyncCommandBus(),
            $container->get(Clock::class),
            new SpyCatalogLogger(),
            new SpyEventPublisher(),
            new SpyQuickEntryContents(),
            new SpyPrintingHoldings(),
        ))(new SyncSetContent($set->id()->toString()));

        $container->get('doctrine')->getManager()->clear();
        $stored = array_map(static fn (Card $card): array => [$card->number(), $card->sourceCardId(), $card->id()->toString()], $cards->ofSet($set->id()));
        usort($stored, static fn (array $a, array $b): int => $a[0] <=> $b[0]);
        self::assertSame(['103', 'cg', $ids['cg']], $stored[0]);
        self::assertSame(['105', 'dm', $ids['dm']], $stored[1]);
        self::assertSame(['107', 'fs'], [$stored[2][0], $stored[2][1]]);
        self::assertCount(3, $stored);
    }
}

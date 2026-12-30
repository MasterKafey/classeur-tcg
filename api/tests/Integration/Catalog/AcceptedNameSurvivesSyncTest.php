<?php

declare(strict_types=1);

namespace App\Tests\Integration\Catalog;

use App\Catalog\Application\Command\AcceptNameCorrection;
use App\Catalog\Application\Command\AcceptNameCorrectionHandler;
use App\Catalog\Application\Command\ProposeNameCorrection;
use App\Catalog\Application\Command\ProposeNameCorrectionHandler;
use App\Catalog\Application\Command\SyncSetContent;
use App\Catalog\Application\Command\SyncSetContentHandler;
use App\Catalog\Domain\Card;
use App\Catalog\Domain\CardId;
use App\Catalog\Domain\Finish;
use App\Catalog\Domain\GameCode;
use App\Catalog\Domain\LocalizedNames;
use App\Catalog\Domain\Port\CardRepository;
use App\Catalog\Domain\Port\NameCorrectionRepository;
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
 * An accepted name is a validated name: a later synchronisation, whose source gives another one, keeps it.
 */
final class AcceptedNameSurvivesSyncTest extends KernelTestCase
{
    public function test_an_accepted_name_survives_a_content_synchronisation(): void
    {
        $container = self::getContainer();
        $sets = $container->get(SetRepository::class);
        $cards = $container->get(CardRepository::class);
        $corrections = $container->get(NameCorrectionRepository::class);
        $clock = $container->get(Clock::class);
        $transaction = $container->get(TransactionalSession::class);

        $set = Set::list(SetId::generate(), GameCode::fromString('yugioh'), 'KEEP', 'Keep set', null, 1, 'Keep set', new \DateTimeImmutable('2026-01-01 00:00:00+00:00'));
        $set->markQueued(new \DateTimeImmutable('2026-01-01 00:00:00+00:00'));
        $sets->save($set);
        $card = Card::create(CardId::generate(), $set->id(), '001', LocalizedNames::fromArray(['en' => 'Dark Magician', 'fr' => 'Magicien']), [], '4242');
        $card->addPrinting(RarityCode::fromString('R'), Finish::Normal);
        $cards->save($card);

        $userId = '0194f2d0-0000-7000-8000-000000000001';
        $id = (new ProposeNameCorrectionHandler($cards, $corrections, $clock))(new ProposeNameCorrection($userId, $card->id()->toString(), 'fr', 'Nom accepté'));
        (new AcceptNameCorrectionHandler($cards, $corrections, $transaction, $clock))(new AcceptNameCorrection($id, '0194f2d0-0000-7000-8000-000000000002'));

        $source = new FakeCatalogSource();
        $source->cards['Keep set'] = [
            new SourceCard('4242', '001', ['en' => 'Dark Magician', 'fr' => 'Autre nom de la source'], [], [new SourcePrinting(RarityCode::fromString('R'), Finish::Normal)]),
        ];
        $sync = new SyncSetContentHandler(
            new TaggedGameRegistry([new FakeGameModule(source: $source)]),
            $sets,
            $cards,
            $container->get(RarityRepository::class),
            $transaction,
            new SpyAsyncCommandBus(),
            $clock,
            new SpyCatalogLogger(),
            new SpyEventPublisher(),
            new SpyQuickEntryContents(),
            new SpyPrintingHoldings(),
        );
        $sync(new SyncSetContent($set->id()->toString()));

        $container->get('doctrine')->getManager()->clear();
        $stored = $cards->find($card->id());
        self::assertNotNull($stored);
        self::assertSame('Nom accepté', $stored->names()->get('fr'));
        self::assertSame(['fr' => 'Nom accepté'], $stored->validatedNames());
    }
}

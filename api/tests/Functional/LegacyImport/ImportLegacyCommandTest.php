<?php

declare(strict_types=1);

namespace App\Tests\Functional\LegacyImport;

use App\Catalog\Application\Command\SyncSetList;
use App\Catalog\Application\Command\SyncSetNow;
use App\Catalog\Application\Query\FindSetByCode;
use App\Catalog\Application\Query\GetSetPrintings;
use App\Catalog\Application\Query\PrintingView;
use App\Catalog\Application\Query\SetSummary;
use App\Collection\Application\Command\ImportHoldings;
use App\Collection\Application\Query\GetSetHoldings;
use App\Collection\Application\Query\HoldingView;
use App\Collection\Domain\Port\FollowedSetRepository;
use App\Identity\Domain\Port\UserRepository;
use App\LegacyImport\Application\Port\LegacyCard;
use App\LegacyImport\Application\Port\LegacyHolding;
use App\LegacyImport\Application\Port\LegacyPrice;
use App\LegacyImport\Application\Port\LegacySet;
use App\LegacyImport\Application\Port\LegacySource;
use App\Pricing\Application\Query\GetPrintingPriceHistory;
use App\Pricing\Application\Query\PrintingPriceHistory;
use App\Pricing\Domain\Port\SetMarketLinkRepository;
use App\Shared\Application\CommandBus;
use App\Shared\Application\QueryBus;
use App\Tests\Identity\UserFactory;
use App\Tests\LegacyImport\InMemory\InMemoryLegacySource;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * The fixture catalogue (CATALOG_SOURCE=fixture): DEMO1 loaded beforehand, DEMO2 only listed. The old database is
 * the in-memory source of the test container, filled with synthetic data.
 */
final class ImportLegacyCommandTest extends KernelTestCase
{
    private const EMAIL = 'jean@exemple.fr';

    private InMemoryLegacySource $legacy;
    private string $userId;

    protected function setUp(): void
    {
        self::bootKernel();
        self::assertSame('fixture', $_SERVER['CATALOG_SOURCE'] ?? $_ENV['CATALOG_SOURCE'] ?? null);
        self::assertSame('fixture', $_SERVER['PRICE_SOURCE'] ?? $_ENV['PRICE_SOURCE'] ?? null);
        $container = self::getContainer();
        $container->get(Connection::class)->executeStatement("DELETE FROM catalog_set WHERE code IN ('DEMO1', 'DEMO2')");
        $commands = $container->get(CommandBus::class);
        $commands->dispatch(new SyncSetList('yugioh'));
        $commands->dispatch(new SyncSetNow($this->set('DEMO1')->id));
        self::assertSame('ready', $this->set('DEMO1')->status);
        self::assertSame('listed', $this->set('DEMO2')->status);

        $user = UserFactory::active(self::EMAIL);
        $container->get(UserRepository::class)->save($user);
        $this->userId = $user->id()->toString();

        $legacy = $container->get(LegacySource::class);
        $this->legacy = $legacy
            ->addUser('jean')
            ->addSet(new LegacySet('DEMO1', 'Demo Set: Mistwardens', 'fr', 9901))
            ->addSet(new LegacySet('DEMO2', 'Demo Set: Clockwork Tides', 'fr', null))
            ->addCard(new LegacyCard('DEMO1', '001', 'Mistwarden Sentinel', 'Sentinelle Gardebrume', ['C']))
            ->addCard(new LegacyCard('DEMO1', '002', 'Mistwarden Archer', 'Archère de la Brume', ['C']))
            ->addCard(new LegacyCard('DEMO2', '003', 'Brass Leviathan', null, ['UR']))
            ->addHolding('jean', new LegacyHolding('DEMO1', '001', 'C', 2))
            ->addHolding('jean', new LegacyHolding('DEMO1', '005', 'UR', 1))
            ->addHolding('jean', new LegacyHolding('DEMO2', '003', 'UR', 3))
            ->addPrice(new LegacyPrice('2026-12-01', 'DEMO1', '001', 'C', 0.15, 0.05, 0.12, 0.1, 0.11, 0.13));
    }

    public function test_a_full_import_then_a_replay(): void
    {
        $tester = $this->tester();

        self::assertSame(0, $tester->execute(['--user' => 'Jean@Exemple.fr']));

        $display = $tester->getDisplay();
        self::assertMatchesRegularExpression('/DEMO1\s+prête\s+3 \/ 3\s+0\s+1\s+1\s+1/u', $display);
        self::assertMatchesRegularExpression('/DEMO2\s+chargée\s+3 \/ 3\s+0\s+0\s+0\s+0/u', $display);
        self::assertStringContainsString('Lignes de possession : 3 reprises, 0 déjà reprises.', $display);
        self::assertStringContainsString('Tous les exemplaires sont repris (6).', $display);

        $demo1 = $this->set('DEMO1');
        $demo2 = $this->set('DEMO2');
        self::assertSame('ready', $demo2->status);
        $followed = self::getContainer()->get(FollowedSetRepository::class);
        self::assertTrue($followed->isFollowed($this->userId, $demo1->id));
        self::assertTrue($followed->isFollowed($this->userId, $demo2->id));
        self::assertSame([['001', 'C', 'fr', 2], ['005', 'UR', 'fr', 1]], $this->holdings($demo1->id));
        self::assertSame([['003', 'UR', 'fr', 3]], $this->holdings($demo2->id));
        $printing = $this->printing($demo1->id, '001', 'C');
        self::assertSame('Archère de la Brume', $this->printing($demo1->id, '002', 'C')->cardNames['fr']);
        $history = self::getContainer()->get(QueryBus::class)->ask(new GetPrintingPriceHistory($printing->printingId));
        self::assertInstanceOf(PrintingPriceHistory::class, $history);
        self::assertContains('2026-12-01', array_map(static fn ($price): string => $price->date, $history->history));
        $link = self::getContainer()->get(SetMarketLinkRepository::class)->get($demo1->id);
        self::assertNotNull($link);
        self::assertTrue($link->isManual());
        self::assertSame(9901, $link->expansionId());

        self::assertSame(0, $tester->execute(['--user' => self::EMAIL]));

        $replay = $tester->getDisplay();
        self::assertMatchesRegularExpression('/DEMO1\s+prête\s+3 \/ 3\s+0\s+0\s+2\s+0/u', $replay);
        self::assertMatchesRegularExpression('/DEMO2\s+prête\s+3 \/ 3\s+0\s+0\s+0\s+0/u', $replay);
        self::assertStringContainsString('Lignes de possession : 0 reprises, 3 déjà reprises.', $replay);
        self::assertSame([['001', 'C', 'fr', 2], ['005', 'UR', 'fr', 1]], $this->holdings($demo1->id));
    }

    public function test_an_unmatched_line_is_listed_and_exits_2(): void
    {
        $this->legacy->addHolding('jean', new LegacyHolding('DEMO1', '001', 'UR', 1));

        $tester = $this->tester();

        self::assertSame(2, $tester->execute(['--user' => self::EMAIL]));
        self::assertStringContainsString('DEMO1 001 UR ×1 (rareté absente)', $tester->getDisplay());
        self::assertSame([['001', 'C', 'fr', 2], ['005', 'UR', 'fr', 1]], $this->holdings($this->set('DEMO1')->id));
    }

    public function test_fewer_copies_imported_than_in_the_old_site_exit_2_with_a_warning(): void
    {
        // An earlier import brought DEMO1 001 C with fewer copies than the old site now holds.
        self::getContainer()->get(CommandBus::class)->dispatch(new ImportHoldings($this->userId, [
            ['printingId' => $this->printing($this->set('DEMO1')->id, '001', 'C')->printingId, 'language' => 'fr', 'quantity' => 1],
        ]));

        $tester = $this->tester();

        self::assertSame(2, $tester->execute(['--user' => self::EMAIL]));
        self::assertStringContainsString("DEMO1 : 3 exemplaires dans l'ancien site, 2 repris", (string) preg_replace('/\s+/', ' ', $tester->getDisplay()));
    }

    public function test_an_unknown_user_exits_1_without_writing(): void
    {
        $tester = $this->tester();

        self::assertSame(1, $tester->execute(['--user' => 'inconnu@exemple.fr']));
        self::assertStringContainsString("Inscris-toi d'abord sur le site avec cette adresse.", $tester->getDisplay());
        self::assertSame('listed', $this->set('DEMO2')->status);
    }

    public function test_several_old_accounts_without_legacy_user_exit_1(): void
    {
        $this->legacy->addUser('marie');

        $tester = $this->tester();

        self::assertSame(1, $tester->execute(['--user' => self::EMAIL]));
        self::assertStringContainsString('--legacy-user parmi jean, marie.', (string) preg_replace('/\s+/', ' ', $tester->getDisplay()));
        self::assertSame(0, $tester->execute(['--user' => self::EMAIL, '--legacy-user' => 'Jean']));
    }

    public function test_a_dry_run_writes_nothing(): void
    {
        $tester = $this->tester();

        self::assertSame(2, $tester->execute(['--user' => self::EMAIL, '--dry-run' => true]));

        $display = $tester->getDisplay();
        self::assertStringContainsString('Simulation', $display);
        self::assertMatchesRegularExpression('/DEMO2\s+à charger\s+3 \/ 0\s+1/u', $display);
        self::assertStringContainsString('DEMO2 003 UR ×3 (extension à charger)', $display);
        self::assertSame('listed', $this->set('DEMO2')->status);
        self::assertSame([], $this->holdings($this->set('DEMO1')->id));
        self::assertFalse(self::getContainer()->get(FollowedSetRepository::class)->isFollowed($this->userId, $this->set('DEMO1')->id));
        // A heuristic link may come from the prices refreshed when DEMO1 was loaded; never a manual one here.
        self::assertFalse(self::getContainer()->get(SetMarketLinkRepository::class)->get($this->set('DEMO1')->id)?->isManual() ?? false);
    }

    private function tester(): CommandTester
    {
        \assert(null !== self::$kernel);

        return new CommandTester((new Application(self::$kernel))->find('app:legacy:import'));
    }

    private function set(string $code): SetSummary
    {
        $set = self::getContainer()->get(QueryBus::class)->ask(new FindSetByCode('yugioh', $code));
        self::assertInstanceOf(SetSummary::class, $set);

        return $set;
    }

    private function printing(string $setId, string $number, string $rarity): PrintingView
    {
        /** @var list<PrintingView> $printings */
        $printings = self::getContainer()->get(QueryBus::class)->ask(new GetSetPrintings($setId));
        foreach ($printings as $printing) {
            if ($printing->number === $number && $printing->rarityCode === $rarity) {
                return $printing;
            }
        }
        self::fail(\sprintf('No printing %s %s.', $number, $rarity));
    }

    /**
     * @return list<array{string, string, string, int}> number, rarity, language, quantity
     */
    private function holdings(string $setId): array
    {
        $queries = self::getContainer()->get(QueryBus::class);
        /** @var list<PrintingView> $printings */
        $printings = $queries->ask(new GetSetPrintings($setId));
        $byId = [];
        foreach ($printings as $printing) {
            $byId[$printing->printingId] = $printing;
        }
        /** @var list<HoldingView> $holdings */
        $holdings = $queries->ask(new GetSetHoldings($this->userId, $setId));
        $rows = array_map(static fn (HoldingView $h): array => [$byId[$h->printingId]->number, $byId[$h->printingId]->rarityCode, $h->language, $h->quantity], $holdings);
        sort($rows);

        return $rows;
    }
}

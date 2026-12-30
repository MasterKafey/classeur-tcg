<?php

declare(strict_types=1);

namespace App\Tests\Functional\Catalog;

use App\Catalog\Domain\GameCode;
use App\Catalog\Domain\Port\RegionalNumberingRepository;
use App\Catalog\Domain\Port\SetRepository;
use App\Catalog\Domain\SetStatus;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Tester\CommandTester;

final class SyncCommandsTest extends KernelTestCase
{
    protected function setUp(): void
    {
        self::bootKernel();
        // The fixture source is the only one a test may use.
        self::assertSame('fixture', $_SERVER['CATALOG_SOURCE'] ?? $_ENV['CATALOG_SOURCE'] ?? null);
        self::getContainer()->get(Connection::class)->executeStatement("DELETE FROM catalog_set WHERE code IN ('DEMO1', 'DEMO2')");
    }

    public function test_sync_sets_command_with_fixture_source_creates_demo_sets(): void
    {
        $tester = $this->tester('app:catalog:sync-sets');

        self::assertSame(0, $tester->execute(['game' => 'yugioh']));
        self::assertStringContainsString('2 créées, 0 mises à jour', $tester->getDisplay());

        $sets = self::getContainer()->get(SetRepository::class);
        self::assertNotNull($sets->findByCode(GameCode::fromString('yugioh'), 'DEMO1'));
        self::assertNotNull($sets->findByCode(GameCode::fromString('yugioh'), 'DEMO2'));

        self::assertSame(0, $tester->execute(['game' => 'yugioh']));
        self::assertStringContainsString('0 créées, 0 mises à jour', $tester->getDisplay());
    }

    public function test_sync_sets_command_unknown_game_exits_1(): void
    {
        $tester = $this->tester('app:catalog:sync-sets');

        self::assertSame(1, $tester->execute(['game' => 'nope']));
        self::assertStringContainsString('nope', $tester->getDisplay());
    }

    public function test_sync_set_command_queues_the_set_content(): void
    {
        $this->tester('app:catalog:sync-sets')->execute(['game' => 'yugioh']);
        $tester = $this->tester('app:catalog:sync-set');
        self::assertSame(0, $tester->execute(['game' => 'yugioh', 'code' => 'demo1']));
        self::assertStringContainsString('DEMO1', $tester->getDisplay());

        $set = self::getContainer()->get(SetRepository::class)->findByCode(GameCode::fromString('yugioh'), 'DEMO1');
        // Queued commands run inline in the test env: the fixture set is already past "listed".
        self::assertNotNull($set);
        self::assertNotSame(SetStatus::Listed, $set->status());
    }

    public function test_sync_set_command_unknown_code_exits_1(): void
    {
        $tester = $this->tester('app:catalog:sync-set');

        self::assertSame(1, $tester->execute(['game' => 'yugioh', 'code' => 'MAMO']));
        self::assertStringContainsString('MAMO', $tester->getDisplay());
    }

    public function test_sync_regional_codes_command_gives_the_demo_set_its_french_code_and_numbering(): void
    {
        $this->tester('app:catalog:sync-sets')->execute(['game' => 'yugioh']);
        $tester = $this->tester('app:catalog:sync-regional-codes');

        self::assertSame(0, $tester->execute([]));
        self::assertStringContainsString('1 trouvées, 1 avec un code régional, 1 modifiées, 1 introuvables, 0 carte régionale sans correspondance', $tester->getDisplay(), 'the fixture knows DEMO1 only');

        $set = self::getContainer()->get(SetRepository::class)->findByCode(GameCode::fromString('yugioh'), 'DEMO1');
        self::assertNotNull($set);
        self::assertSame(['fr' => 'DMF'], $set->regionalCodes()->toArray());
        self::assertSame('002', self::getContainer()->get(RegionalNumberingRepository::class)->of($set->id())->numberFor('DMF-F', '001'));

        self::assertSame(0, $tester->execute(['game' => 'yugioh']));
        self::assertStringContainsString('0 modifiées', $tester->getDisplay(), 'a second run changes nothing');
    }

    private function tester(string $name): CommandTester
    {
        return new CommandTester(new Application(self::bootKernel())->find($name));
    }
}

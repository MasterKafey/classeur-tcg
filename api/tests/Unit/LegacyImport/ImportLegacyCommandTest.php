<?php

declare(strict_types=1);

namespace App\Tests\Unit\LegacyImport;

use App\Collection\Domain\Exception\QuantityLimitReached;
use App\LegacyImport\Application\ImportLegacyData;
use App\LegacyImport\Application\Port\LegacyHolding;
use App\LegacyImport\Application\Port\LegacySet;
use App\LegacyImport\Presentation\Console\ImportLegacyCommand;
use App\Tests\LegacyImport\FakeClasseur;
use App\Tests\LegacyImport\InMemory\InMemoryLegacySource;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;

final class ImportLegacyCommandTest extends TestCase
{
    private const USER = '0190d000-0000-7000-8000-000000000001';
    private const AAA = '0190d000-0000-7000-8000-0000000000a0';
    private const AAA_001_C = '0190d000-0000-7000-8000-00000000a01c';

    private FakeClasseur $classeur;
    private CommandTester $tester;

    protected function setUp(): void
    {
        $this->classeur = (new FakeClasseur())
            ->addUser(self::USER, 'jean@exemple.fr')
            ->addSet(self::AAA, 'AAA', 'ready', [[self::AAA_001_C, '0190d000-0000-7000-8000-00000000ca01', '001', 'C', 'Nom']]);
        $legacy = (new InMemoryLegacySource())
            ->addUser('jean')
            ->addSet(new LegacySet('AAA', 'Set AAA', 'fr', null))
            ->addHolding('jean', new LegacyHolding('AAA', '001', 'C', 3));
        $application = new Application();
        $application->addCommand(new ImportLegacyCommand(new ImportLegacyData($legacy, $this->classeur, $this->classeur, $this->classeur)));
        $this->tester = new CommandTester($application->find('app:legacy:import'));
    }

    public function test_every_copy_imported_exits_0(): void
    {
        self::assertSame(0, $this->tester->execute(['--user' => 'jean@exemple.fr']));
    }

    public function test_fewer_copies_than_in_the_old_site_exit_2_with_a_warning_per_set(): void
    {
        $this->classeur->imported[self::AAA_001_C.'|fr'] = 1;

        self::assertSame(2, $this->tester->execute(['--user' => 'jean@exemple.fr']));
        self::assertStringContainsString('AAA : 3 exemplaires dans l\'ancien site, 1 repris', $this->display());
    }

    public function test_a_refused_collection_import_exits_1_with_one_clear_line(): void
    {
        $this->classeur->failImportWith = new QuantityLimitReached();

        self::assertSame(1, $this->tester->execute(['--user' => 'jean@exemple.fr']));
        self::assertStringContainsString('La reprise de la collection a échoué : une quantité dépasserait le plafond d\'exemplaires d\'une version.', $this->display());
    }

    private function display(): string
    {
        return (string) preg_replace('/\s+/', ' ', $this->tester->getDisplay());
    }
}

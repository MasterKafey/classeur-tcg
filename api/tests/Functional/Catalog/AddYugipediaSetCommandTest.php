<?php

declare(strict_types=1);

namespace App\Tests\Functional\Catalog;

use App\Catalog\Domain\GameCode;
use App\Catalog\Domain\Port\SetRepository;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Tester\CommandTester;

final class AddYugipediaSetCommandTest extends KernelTestCase
{
    private const SK2 = 'Set Card Lists:Structure Deck: Kaiba Volume 2 (OCG-JP)';

    protected function setUp(): void
    {
        self::bootKernel();
        self::assertSame('fixture', $_SERVER['CATALOG_SOURCE'] ?? $_ENV['CATALOG_SOURCE'] ?? null);
    }

    public function test_it_lists_the_sets_found_then_adds_one_once(): void
    {
        $tester = new CommandTester(new Application(self::bootKernel())->find('app:catalog:add-yugipedia-set'));

        self::assertSame(0, $tester->execute(['game' => 'yugioh', 'query' => 'TKN3']));
        self::assertStringContainsString('Token Pack Version 1.0', $tester->getDisplay());
        self::assertStringContainsString('V Jump Edition 2 Token Pack', $tester->getDisplay());

        self::assertSame(0, $tester->execute(['game' => 'yugioh', '--reference' => self::SK2]));
        $set = self::getContainer()->get(SetRepository::class)->findByCode(GameCode::fromString('yugioh'), 'SK2-JP');
        self::assertNotNull($set);
        self::assertSame(['JP', 'SK2', null], [$set->region(), $set->printedCode(), $set->addedBy()]);

        self::assertSame(1, $tester->execute(['game' => 'yugioh', '--reference' => self::SK2]));
        self::assertStringContainsString('Déjà au catalogue', $tester->getDisplay());
        self::assertSame(1, $tester->execute(['game' => 'yugioh', 'query' => 'Lord of D.']));
    }
}

<?php

declare(strict_types=1);

namespace App\Tests\Integration\Catalog;

use App\Catalog\Application\Port\PrintingDisplayReader;
use App\Catalog\Application\Port\PrintingImageRepository;
use App\Catalog\Domain\Card;
use App\Catalog\Domain\CardId;
use App\Catalog\Domain\Finish;
use App\Catalog\Domain\GameCode;
use App\Catalog\Domain\LocalizedNames;
use App\Catalog\Domain\Port\CardRepository;
use App\Catalog\Domain\Port\RarityRepository;
use App\Catalog\Domain\Port\SetRepository;
use App\Catalog\Domain\PrintingId;
use App\Catalog\Domain\Rarity;
use App\Catalog\Domain\RarityCode;
use App\Catalog\Domain\Set;
use App\Catalog\Domain\SetId;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class DbalPrintingDisplayReaderTest extends KernelTestCase
{
    public function test_it_reads_what_the_showcase_displays_in_one_call(): void
    {
        $game = GameCode::fromString('yugioh');
        $set = Set::list(SetId::generate(), $game, 'PDSP1', 'Display set', new \DateTimeImmutable('2022-11-17'), 100, 'ref', new \DateTimeImmutable('2026-06-10 12:00:00+00:00'));
        self::getContainer()->get(SetRepository::class)->save($set);
        // PDX has no rarity row: its sort order is 900.
        self::getContainer()->get(RarityRepository::class)->upsertAll($game, [
            new Rarity($game, RarityCode::fromString('PDSR'), 'Super', 'SR', 30, false, '/^$/', 'sr', null),
        ]);
        $card = Card::create(CardId::generate(), $set->id(), '001', LocalizedNames::fromArray(['en' => 'Dragon', 'fr' => 'Dragon FR']), [], 'x');
        $card->attachImage('yugioh/PDSP1/001.jpg');
        $withOwnImage = $card->addPrinting(RarityCode::fromString('PDSR'), Finish::Normal);
        $withCardImage = $card->addPrinting(RarityCode::fromString('PDX'), Finish::Normal);
        self::assertNotNull($withOwnImage);
        self::assertNotNull($withCardImage);
        $bare = Card::create(CardId::generate(), $set->id(), '002', LocalizedNames::fromArray(['en' => 'Bare']), [], 'y');
        $withoutImage = $bare->addPrinting(RarityCode::fromString('PDSR'), Finish::Normal);
        self::assertNotNull($withoutImage);
        self::getContainer()->get(CardRepository::class)->save($card);
        self::getContainer()->get(CardRepository::class)->save($bare);
        self::getContainer()->get(PrintingImageRepository::class)->attach($withOwnImage->id(), 'yugioh/PDSP1/001-PDSR.jpg');

        $unknown = PrintingId::generate();
        $rows = self::getContainer()->get(PrintingDisplayReader::class)->displays([$withOwnImage->id(), $withCardImage->id(), $withoutImage->id(), $unknown]);

        self::assertCount(3, $rows);
        self::assertArrayNotHasKey($unknown->toString(), $rows);
        $own = $rows[$withOwnImage->id()->toString()];
        self::assertSame($card->id()->toString(), $own->cardId);
        self::assertSame($set->id()->toString(), $own->setId);
        self::assertSame(['PDSP1', 'Display set', 'yugioh', '001'], [$own->setCode, $own->setName, $own->game, $own->number]);
        self::assertSame(['en' => 'Dragon', 'fr' => 'Dragon FR'], $own->names);
        self::assertSame(['PDSR', 30], [$own->rarity, $own->raritySortOrder]);
        self::assertSame('yugioh/PDSP1/001-PDSR.jpg', $own->imageKey, 'the image of the printing wins');
        $fallback = $rows[$withCardImage->id()->toString()];
        self::assertSame('yugioh/PDSP1/001.jpg', $fallback->imageKey, 'else the image of the card');
        self::assertSame(['PDX', 900], [$fallback->rarity, $fallback->raritySortOrder]);
        self::assertNull($rows[$withoutImage->id()->toString()]->imageKey);
        self::assertSame([], self::getContainer()->get(PrintingDisplayReader::class)->displays([]));
    }
}

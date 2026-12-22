<?php

declare(strict_types=1);

namespace App\Tests\Integration\Catalog;

use App\Catalog\Application\Port\PrintingImageRepository;
use App\Catalog\Domain\Card;
use App\Catalog\Domain\CardId;
use App\Catalog\Domain\Finish;
use App\Catalog\Domain\GameCode;
use App\Catalog\Domain\LocalizedNames;
use App\Catalog\Domain\Port\CardRepository;
use App\Catalog\Domain\Port\SetRepository;
use App\Catalog\Domain\PrintingId;
use App\Catalog\Domain\RarityCode;
use App\Catalog\Domain\Set;
use App\Catalog\Domain\SetId;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class DbalPrintingImageRepositoryTest extends KernelTestCase
{
    private const NOW = '2026-06-10 12:00:00+00:00';

    private function images(): PrintingImageRepository
    {
        return self::getContainer()->get(PrintingImageRepository::class);
    }

    /**
     * @return array{SetId, list<PrintingId>}
     */
    private function seedSet(string $game, string $code, int $printings): array
    {
        $set = Set::list(SetId::generate(), GameCode::fromString($game), $code, 'Set '.$code, new \DateTimeImmutable('2022-11-17'), 100, 'ref', new \DateTimeImmutable(self::NOW));
        self::getContainer()->get(SetRepository::class)->save($set);

        $card = Card::create(CardId::generate(), $set->id(), '001', LocalizedNames::fromArray(['en' => 'Card']), [], 'x');
        $ids = [];
        foreach (['C', 'R', 'SR', 'UR'] as $index => $rarity) {
            if ($index >= $printings) {
                break;
            }
            $printing = $card->addPrinting(RarityCode::fromString($rarity), Finish::Normal);
            self::assertNotNull($printing);
            $ids[] = $printing->id();
        }
        self::getContainer()->get(CardRepository::class)->save($card);

        return [$set->id(), $ids];
    }

    public function test_attach_stores_the_key_and_clears_the_attempt(): void
    {
        [$set, $ids] = $this->seedSet('yugioh', 'PIMG1', 2);
        $images = $this->images();

        self::assertSame([], $images->imageKeysOfSet($set));
        self::assertEqualsCanonicalizing($this->strings($ids), $this->strings($images->printingsWithoutImage($set)));

        $images->recordAttempt($ids[0], new \DateTimeImmutable('2026-06-09 00:00:00+00:00'));
        $images->attach($ids[0], 'yugioh/PIMG1/001-C.jpg');

        self::assertSame([$ids[0]->toString() => 'yugioh/PIMG1/001-C.jpg'], $images->imageKeysOfSet($set));
        self::assertSame($this->strings([$ids[1]]), $this->strings($images->printingsWithoutImage($set)));
        // The other printing has no row yet: the set still counts as missing.
        self::assertSame([$set->toString()], $this->strings($images->setIdsWithMissingPrintingImages([$set], new \DateTimeImmutable('2030-01-01'))));
    }

    public function test_record_attempt_never_erases_an_existing_image(): void
    {
        [$set, $ids] = $this->seedSet('yugioh', 'PIMG2', 1);
        $images = $this->images();

        $images->attach($ids[0], 'yugioh/PIMG2/001-C.jpg');
        $images->recordAttempt($ids[0], new \DateTimeImmutable('2026-06-09 00:00:00+00:00'));

        self::assertSame([$ids[0]->toString() => 'yugioh/PIMG2/001-C.jpg'], $images->imageKeysOfSet($set));
    }

    public function test_sets_with_missing_printing_images(): void
    {
        [$never] = $this->seedSet('yugioh', 'PIMG3', 1);
        [$recent, $recentIds] = $this->seedSet('yugioh', 'PIMG4', 1);
        [$old, $oldIds] = $this->seedSet('yugioh', 'PIMG5', 1);
        [$done, $doneIds] = $this->seedSet('yugioh', 'PIMG6', 1);
        [$magic] = $this->seedSet('magic', 'PIMG7', 1);
        [$notAsked] = $this->seedSet('yugioh', 'PIMG8', 1);
        $images = $this->images();
        $staleBefore = new \DateTimeImmutable('2026-06-05 00:00:00+00:00');

        $images->recordAttempt($recentIds[0], new \DateTimeImmutable('2026-06-09 00:00:00+00:00'));
        $images->recordAttempt($oldIds[0], new \DateTimeImmutable('2026-06-01 00:00:00+00:00'));
        $images->attach($doneIds[0], 'yugioh/PIMG6/001-C.jpg');

        $missing = $images->setIdsWithMissingPrintingImages([$never, $recent, $old, $done, $magic], $staleBefore);

        self::assertEqualsCanonicalizing([$never->toString(), $old->toString()], $this->strings($missing));
        self::assertNotContains($notAsked->toString(), $this->strings($missing));
        self::assertSame([], $images->setIdsWithMissingPrintingImages([], $staleBefore));
    }

    /**
     * @param list<PrintingId|SetId> $ids
     *
     * @return list<string>
     */
    private function strings(array $ids): array
    {
        return array_map(static fn (PrintingId|SetId $id): string => $id->toString(), $ids);
    }
}

<?php

declare(strict_types=1);

namespace App\Tests\Unit\Catalog\Application;

use App\Catalog\Application\Command\DownloadSetImages;
use App\Catalog\Application\Command\DownloadSetImagesHandler;
use App\Catalog\Domain\Card;
use App\Catalog\Domain\CardId;
use App\Catalog\Domain\Exception\SetNotFound;
use App\Catalog\Domain\GameCode;
use App\Catalog\Domain\LocalizedNames;
use App\Catalog\Domain\Set;
use App\Catalog\Domain\SetId;
use App\Catalog\Infrastructure\Game\TaggedGameRegistry;
use App\Tests\Catalog\DetachedCardRepository;
use App\Tests\Catalog\DetachedSetRepository;
use App\Tests\Catalog\FakeCatalogSource;
use App\Tests\Catalog\FakeGameModule;
use App\Tests\Catalog\FakeImageFetcher;
use App\Tests\Catalog\InMemory\InMemoryImageStorage;
use App\Tests\Catalog\SpyCatalogLogger;
use PHPUnit\Framework\TestCase;

final class DownloadSetImagesHandlerTest extends TestCase
{
    private DetachedSetRepository $sets;
    private DetachedCardRepository $cards;
    private InMemoryImageStorage $storage;
    private FakeImageFetcher $fetcher;
    private SpyCatalogLogger $logger;
    private DownloadSetImagesHandler $handler;

    protected function setUp(): void
    {
        $this->sets = new DetachedSetRepository();
        $this->cards = new DetachedCardRepository();
        $this->storage = new InMemoryImageStorage();
        $this->fetcher = new FakeImageFetcher();
        $this->logger = new SpyCatalogLogger();
        $this->handler = new DownloadSetImagesHandler(
            new TaggedGameRegistry([new FakeGameModule(source: new FakeCatalogSource())]),
            $this->sets,
            $this->cards,
            $this->storage,
            $this->fetcher,
            $this->logger,
        );
    }

    public function test_download_images_stores_missing_images_and_continues_after_a_failure(): void
    {
        $set = $this->set('LOB');
        $this->card($set, '001', 'c1');
        $this->card($set, '002', 'c2');
        $this->card($set, '003', 'c3', imageKey: 'yugioh/LOB/003.jpg');
        $this->storage->put('yugioh/LOB/003.jpg', 'already there');
        $this->card($set, '004', 'c4');
        $this->storage->put('yugioh/LOB/004.jpg', 'stored earlier');
        $this->card($set, '005', 'c5', imageKey: 'yugioh/LOB/005.jpg');
        $this->fetcher->failing = [FakeCatalogSource::IMAGE_BASE.'c2.jpg'];

        ($this->handler)(new DownloadSetImages($set->id()->toString()));

        self::assertSame([
            FakeCatalogSource::IMAGE_BASE.'c1.jpg',
            FakeCatalogSource::IMAGE_BASE.'c2.jpg',
            FakeCatalogSource::IMAGE_BASE.'c5.jpg',
        ], $this->fetcher->fetched);

        $keys = [];
        foreach ($this->cards->ofSet($set->id()) as $card) {
            $keys[$card->number()] = $card->imageKey();
        }
        self::assertSame([
            '001' => 'yugioh/LOB/001.jpg',
            '002' => null,
            '003' => 'yugioh/LOB/003.jpg',
            '004' => 'yugioh/LOB/004.jpg',
            '005' => 'yugioh/LOB/005.jpg',
        ], $keys);
        self::assertSame(3, $this->cards->saves, 'only the cards whose image changed are saved');

        self::assertSame(FakeImageFetcher::bytesFor(FakeCatalogSource::IMAGE_BASE.'c1.jpg'), $this->stored('yugioh/LOB/001.jpg'));
        self::assertSame(FakeImageFetcher::bytesFor(FakeCatalogSource::IMAGE_BASE.'c5.jpg'), $this->stored('yugioh/LOB/005.jpg'));
        self::assertSame('already there', $this->stored('yugioh/LOB/003.jpg'));
        self::assertSame('stored earlier', $this->stored('yugioh/LOB/004.jpg'));
        self::assertFalse($this->storage->exists('yugioh/LOB/002.jpg'));

        self::assertSame([[
            'level' => 'warning',
            'message' => 'Catalog card image download failed',
            'context' => ['set' => $set->id()->toString(), 'number' => '002', 'reason' => 'unreachable: '.FakeCatalogSource::IMAGE_BASE.'c2.jpg'],
        ]], $this->logger->entries);
    }

    public function test_a_number_unfit_for_a_file_name_is_skipped_with_a_log(): void
    {
        $set = $this->set('LOB');
        $this->card($set, '../01', 'bad');
        $this->card($set, 'A01234567890', 'long');
        $this->card($set, 'A-01', 'good');

        ($this->handler)(new DownloadSetImages($set->id()->toString()));

        self::assertSame([FakeCatalogSource::IMAGE_BASE.'good.jpg'], $this->fetcher->fetched);
        self::assertTrue($this->storage->exists('yugioh/LOB/A-01.jpg'));
        $warnings = $this->logger->warnings();
        self::assertCount(2, $warnings);
        self::assertSame('Catalog card number unfit for an image file name', $warnings[0]['message']);
        self::assertSame(['set' => $set->id()->toString(), 'number' => '../01'], $warnings[0]['context']);
        self::assertSame('A01234567890', $warnings[1]['context']['number']);
    }

    public function test_a_set_code_unfit_for_a_path_downloads_nothing(): void
    {
        $set = $this->set('SD.1');
        $this->card($set, '001', 'c1');

        ($this->handler)(new DownloadSetImages($set->id()->toString()));

        self::assertSame([], $this->fetcher->fetched);
        self::assertSame([[
            'level' => 'warning',
            'message' => 'Catalog set code unfit for an image path',
            'context' => ['set' => $set->id()->toString(), 'code' => 'SD.1'],
        ]], $this->logger->entries);
    }

    public function test_unknown_set_is_refused(): void
    {
        $this->expectException(SetNotFound::class);

        ($this->handler)(new DownloadSetImages(SetId::generate()->toString()));
    }

    private function set(string $code): Set
    {
        $set = Set::list(SetId::generate(), GameCode::fromString('yugioh'), $code, $code, null, 10, $code, new \DateTimeImmutable('2026-01-01 00:00:00+00:00'));
        $this->sets->seed($set);

        return $set;
    }

    private function card(Set $set, string $number, string $sourceId, ?string $imageKey = null): void
    {
        $card = Card::create(CardId::generate(), $set->id(), $number, LocalizedNames::fromArray(['en' => 'Card '.$number]), [], $sourceId);
        if (null !== $imageKey) {
            $card->attachImage($imageKey);
        }
        $this->cards->seed($card);
    }

    private function stored(string $key): string
    {
        $path = $this->storage->absolutePath($key);
        self::assertNotNull($path);

        return (string) file_get_contents($path);
    }
}

<?php

declare(strict_types=1);

namespace App\Tests\Unit\Catalog\Application;

use App\Catalog\Application\Command\DownloadSetImages;
use App\Catalog\Application\Command\DownloadSetImagesHandler;
use App\Catalog\Domain\Card;
use App\Catalog\Domain\CardId;
use App\Catalog\Domain\Exception\SetNotFound;
use App\Catalog\Domain\Finish;
use App\Catalog\Domain\GameCode;
use App\Catalog\Domain\LocalizedNames;
use App\Catalog\Domain\RarityCode;
use App\Catalog\Domain\Set;
use App\Catalog\Domain\SetId;
use App\Catalog\Domain\SetOrigin;
use App\Catalog\Infrastructure\Game\TaggedGameRegistry;
use App\Tests\Catalog\DetachedCardRepository;
use App\Tests\Catalog\DetachedSetRepository;
use App\Tests\Catalog\FakeCatalogSource;
use App\Tests\Catalog\FakeGameModule;
use App\Tests\Catalog\FakeImageConverter;
use App\Tests\Catalog\FakeImageFetcher;
use App\Tests\Catalog\FakeOnDemandSetSource;
use App\Tests\Catalog\InMemory\InMemoryImageStorage;
use App\Tests\Catalog\SpyCatalogLogger;
use App\Tests\Shared\FrozenClock;
use PHPUnit\Framework\TestCase;

final class DownloadSetImagesHandlerTest extends TestCase
{
    private DetachedSetRepository $sets;
    private DetachedCardRepository $cards;
    private InMemoryImageStorage $storage;
    private FakeImageFetcher $fetcher;
    private SpyCatalogLogger $logger;
    private FakeOnDemandSetSource $onDemand;
    private DownloadSetImagesHandler $handler;

    protected function setUp(): void
    {
        $this->sets = new DetachedSetRepository();
        $this->cards = new DetachedCardRepository();
        $this->storage = new InMemoryImageStorage();
        $this->fetcher = new FakeImageFetcher();
        $this->logger = new SpyCatalogLogger();
        $this->onDemand = new FakeOnDemandSetSource();
        $this->handler = new DownloadSetImagesHandler(
            new TaggedGameRegistry([new FakeGameModule(source: new FakeCatalogSource())]),
            $this->sets,
            $this->cards,
            $this->storage,
            $this->fetcher,
            new FakeImageConverter(),
            $this->logger,
            new FrozenClock('2026-12-19 04:30:00+00:00'),
            $this->onDemand,
        );
    }

    public function test_a_set_added_on_demand_takes_the_image_of_its_first_rarity_from_its_own_source(): void
    {
        $reference = 'Set Card Lists:Structure Deck: Kaiba Volume 2 (OCG-JP)';
        $set = Set::addOnDemand(SetId::generate(), GameCode::fromString('yugioh'), SetOrigin::Yugipedia, 'SK2-JP', 'SK2', 'JP', 'Structure Deck: Kaiba Volume 2', null, 57, $reference, new \DateTimeImmutable('2026-01-01 00:00:00+00:00'));
        $this->sets->seed($set);
        foreach (['014' => ['C'], '020' => ['UR'], '021' => ['C']] as $number => $rarities) {
            $card = Card::create(CardId::generate(), $set->id(), $number, LocalizedNames::fromArray(['en' => 'Card '.$number]), [], 'Card '.$number);
            foreach ($rarities as $rarity) {
                $card->addPrinting(RarityCode::fromString($rarity), Finish::Normal);
            }
            $this->cards->seed($card);
        }
        $this->onDemand->images[$reference] = [
            '014' => ['C' => 'https://img.yugipedia.com/f/fd/LordofD-SK2-JP-C.jpg'],
            '020' => ['SR' => 'https://img.yugipedia.com/x/xx/other.jpg', 'UR' => 'https://img.yugipedia.com/a/ab/Shrink-SK2-JP-UR.jpg'],
        ];

        ($this->handler)(new DownloadSetImages($set->id()->toString()));

        self::assertSame(['https://img.yugipedia.com/f/fd/LordofD-SK2-JP-C.jpg', 'https://img.yugipedia.com/a/ab/Shrink-SK2-JP-UR.jpg'], $this->fetcher->fetched);
        $keys = [];
        foreach ($this->cards->ofSet($set->id()) as $card) {
            $keys[$card->number()] = $card->imageKey();
        }
        $folder = 'yugioh/'.$set->imageFolder().'/';
        self::assertSame(['014' => $folder.'014.jpg', '020' => $folder.'020.jpg', '021' => null], $keys, 'stored in the folder of the set, a card without image noted as attempted');
    }

    public function test_a_set_of_the_source_taking_the_code_of_a_moved_set_added_on_demand_downloads_its_own_images(): void
    {
        $reference = 'Set Card Lists:Token Pack Version 1.0 (TCG-EN)';
        $added = Set::addOnDemand(SetId::generate(), GameCode::fromString('yugioh'), SetOrigin::Yugipedia, 'TKN3', 'TKN3', 'EN', 'Token Pack Version 1.0', null, 7, $reference, new \DateTimeImmutable('2026-01-01 00:00:00+00:00'));
        $this->sets->seed($added);
        $token = Card::create(CardId::generate(), $added->id(), '001', LocalizedNames::fromArray(['en' => 'Token (Grinder Token)']), [], 'Token (card)|Grinder Token');
        $token->addPrinting(RarityCode::fromString('C'), Finish::Normal);
        $this->cards->seed($token);
        $this->onDemand->images[$reference] = ['001' => ['C' => 'https://img.yugipedia.com/x/xx/Token-TKN3-EN-C-UE-Grinder.png']];
        ($this->handler)(new DownloadSetImages($added->id()->toString()));
        $moved = $this->sets->get($added->id());
        $moved->moveToCode('TKN3-2');
        $this->sets->save($moved);
        $claimed = $this->set('TKN3');
        $this->card($claimed, '001', 'c1');

        ($this->handler)(new DownloadSetImages($claimed->id()->toString()));

        self::assertSame(['https://img.yugipedia.com/x/xx/Token-TKN3-EN-C-UE-Grinder.png', FakeCatalogSource::IMAGE_BASE.'c1.jpg'], $this->fetcher->fetched, 'never the image of the moved set');
        self::assertSame(FakeImageFetcher::bytesFor(FakeCatalogSource::IMAGE_BASE.'c1.jpg'), $this->stored('yugioh/TKN3/001.jpg'));
        $kept = $this->cards->ofSet($added->id())[0]->imageKey();
        self::assertNotNull($kept);
        self::assertSame(FakeImageFetcher::bytesFor('https://img.yugipedia.com/x/xx/Token-TKN3-EN-C-UE-Grinder.png'), $this->stored($kept), 'the moved set keeps its image');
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
        self::assertSame(4, $this->cards->saves, 'only the cards whose image changed, or whose download failed, are saved');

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

    public function test_a_failed_download_records_the_attempt_and_a_forced_run_tries_again(): void
    {
        $set = $this->set('LOB');
        $this->card($set, '001', 'c1');
        $this->card($set, '002', 'c2');
        $this->fetcher->failing = [FakeCatalogSource::IMAGE_BASE.'c2.jpg'];

        ($this->handler)(new DownloadSetImages($set->id()->toString()));

        $attempts = [];
        foreach ($this->cards->ofSet($set->id()) as $card) {
            $attempts[$card->number()] = $card->imageAttemptedAt()?->format('c');
        }
        self::assertSame(['001' => null, '002' => '2026-12-19T04:30:00+00:00'], $attempts, 'only the failed card carries an attempt');

        // The same job, run by a synchronisation an administrator forced: the 7-day delay only concerns the daily refresh.
        $this->fetcher->failing = [];
        $this->fetcher->fetched = [];
        ($this->handler)(new DownloadSetImages($set->id()->toString()));

        self::assertSame([FakeCatalogSource::IMAGE_BASE.'c2.jpg'], $this->fetcher->fetched);
    }

    public function test_a_set_code_unfit_for_a_path_records_an_attempt_for_each_card_without_image(): void
    {
        $set = $this->set('SD.1');
        $this->card($set, '001', 'c1');
        $this->card($set, '002', 'c2', imageKey: 'yugioh/SD.1/002.jpg');

        ($this->handler)(new DownloadSetImages($set->id()->toString()));

        $cards = $this->cards->ofSet($set->id());
        self::assertEquals(new \DateTimeImmutable('2026-12-19 04:30:00+00:00'), $cards[0]->imageAttemptedAt());
        self::assertNull($cards[1]->imageAttemptedAt());
    }

    public function test_number_with_symbol_gets_a_hashed_file_name(): void
    {
        $set = $this->set('LOB');
        $this->card($set, '7★', 'star');
        $this->card($set, 'A01234567890', 'long');
        $this->card($set, 'A-01', 'plain');

        ($this->handler)(new DownloadSetImages($set->id()->toString()));

        $keys = [];
        foreach ($this->cards->ofSet($set->id()) as $card) {
            $keys[$card->number()] = $card->imageKey();
        }
        self::assertMatchesRegularExpression('#\Ayugioh/LOB/h-[0-9a-f]{8}\.jpg\z#', (string) $keys['7★']);
        self::assertMatchesRegularExpression('#\Ayugioh/LOB/h-[0-9a-f]{8}\.jpg\z#', (string) $keys['A01234567890']);
        self::assertSame('yugioh/LOB/A-01.jpg', $keys['A-01']);
        self::assertTrue($this->storage->exists((string) $keys['7★']));
        self::assertCount(3, $this->fetcher->fetched);
        self::assertSame([], $this->logger->warnings());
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

    public function test_a_jpeg_card_image_is_stored_byte_for_byte(): void
    {
        $set = $this->set('LOB');
        $this->card($set, '001', 'c1');

        ($this->handler)(new DownloadSetImages($set->id()->toString()));

        self::assertSame(FakeImageFetcher::bytesFor(FakeCatalogSource::IMAGE_BASE.'c1.jpg'), $this->stored('yugioh/LOB/001.jpg'));
    }

    public function test_a_webp_card_image_is_stored_converted(): void
    {
        $set = $this->set('LOB');
        $this->card($set, '001', 'c1');
        $webp = "RIFF\x00\x00\x00\x00WEBPVP8X";
        $this->fetcher->bodies[FakeCatalogSource::IMAGE_BASE.'c1.jpg'] = $webp;

        ($this->handler)(new DownloadSetImages($set->id()->toString()));

        self::assertSame('jpeg600:'.$webp, $this->stored('yugioh/LOB/001.jpg'));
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

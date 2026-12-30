<?php

declare(strict_types=1);

namespace App\Tests\Unit\Catalog\Application\Command;

use App\Catalog\Application\Command\DownloadPrintingImages;
use App\Catalog\Application\Command\DownloadPrintingImagesHandler;
use App\Catalog\Application\Exception\ImageUnavailable;
use App\Catalog\Domain\Card;
use App\Catalog\Domain\CardId;
use App\Catalog\Domain\Exception\SetNotFound;
use App\Catalog\Domain\Finish;
use App\Catalog\Domain\GameCode;
use App\Catalog\Domain\LocalizedNames;
use App\Catalog\Domain\Port\PrintingImageSource;
use App\Catalog\Domain\PrintingId;
use App\Catalog\Domain\RarityCode;
use App\Catalog\Domain\Set;
use App\Catalog\Domain\SetId;
use App\Catalog\Domain\SetOrigin;
use App\Catalog\Infrastructure\Game\TaggedGameRegistry;
use App\Tests\Catalog\DetachedCardRepository;
use App\Tests\Catalog\DetachedSetRepository;
use App\Tests\Catalog\FakeGameModule;
use App\Tests\Catalog\FakeImageConverter;
use App\Tests\Catalog\FakeImageFetcher;
use App\Tests\Catalog\FakeOnDemandSetSource;
use App\Tests\Catalog\InMemory\InMemoryImageStorage;
use App\Tests\Catalog\InMemory\InMemoryPrintingImageRepository;
use App\Tests\Catalog\SpyCatalogLogger;
use App\Tests\Shared\FrozenClock;
use PHPUnit\Framework\TestCase;

final class DownloadPrintingImagesHandlerTest extends TestCase
{
    private const NOW = '2026-12-19 04:30:00+00:00';

    private DetachedSetRepository $sets;
    private DetachedCardRepository $cards;
    private InMemoryPrintingImageRepository $printingImages;
    private InMemoryImageStorage $storage;
    private FakeImageFetcher $fetcher;
    private FakeImageConverter $converter;
    private SpyCatalogLogger $logger;
    private FakeOnDemandSetSource $onDemand;

    /** @var array<string, array<string, string>|\Throwable> English name => answer of the source */
    private array $answers = [];

    /** @var list<array{string, string, list<string>}> */
    private array $asked = [];

    protected function setUp(): void
    {
        $this->sets = new DetachedSetRepository();
        $this->cards = new DetachedCardRepository();
        $this->printingImages = new InMemoryPrintingImageRepository($this->cards);
        $this->storage = new InMemoryImageStorage();
        $this->fetcher = new FakeImageFetcher();
        $this->converter = new FakeImageConverter();
        $this->logger = new SpyCatalogLogger();
        $this->onDemand = new FakeOnDemandSetSource();
    }

    public function test_a_set_added_on_demand_takes_its_images_by_number_from_its_own_source(): void
    {
        $reference = 'Set Card Lists:Token Pack Version 1.0 (TCG-EN)';
        $set = Set::addOnDemand(SetId::generate(), GameCode::fromString('yugioh'), SetOrigin::Yugipedia, 'TKN3', 'TKN3', 'EN', 'Token Pack Version 1.0', null, 7, $reference, new \DateTimeImmutable('2026-01-01 00:00:00+00:00'));
        $this->sets->seed($set);
        $grinder = $this->card($set, '001', 'Token (Grinder Token)', ['C']);
        $this->card($set, '002', 'Token (Skyblaster Token)', ['C']);
        $this->onDemand->images[$reference] = ['001' => ['C' => 'https://img.yugipedia.com/1/12/Token-TKN3-EN-C-UE-Grinder.png']];

        // The game's printing image source is never asked for such a set.
        $this->process($set);

        self::assertSame([], $this->asked);
        self::assertSame(['https://img.yugipedia.com/1/12/Token-TKN3-EN-C-UE-Grinder.png'], $this->fetcher->fetched);
        // In the folder of the set, never in that of its code: a set of the source may take the code some day.
        self::assertSame([$this->printingId($grinder, 'C') => 'yugioh/'.$set->imageFolder().'/001-C.jpg'], $this->printingImages->imageKeysOfSet($set->id()));
        self::assertFalse($this->storage->exists('yugioh/TKN3/001-C.jpg'));
    }

    public function test_a_found_rarity_is_stored_and_attached_a_missing_one_is_noted_as_attempted(): void
    {
        $set = $this->set('LOB');
        $card = $this->card($set, '001', 'Blue-Eyes White Dragon', ['UR', 'SCR']);
        $this->answers['Blue-Eyes White Dragon'] = ['UR' => 'https://img.yugipedia.com/ur.png'];

        $this->process($set);

        self::assertSame([['LOB', 'Blue-Eyes White Dragon', ['UR', 'SCR']]], $this->asked);
        self::assertSame(['https://img.yugipedia.com/ur.png'], $this->fetcher->fetched);
        self::assertSame([$this->printingId($card, 'UR') => 'yugioh/LOB/001-UR.jpg'], $this->printingImages->imageKeysOfSet($set->id()));
        self::assertSame('jpeg420:'.FakeImageFetcher::bytesFor('https://img.yugipedia.com/ur.png'), $this->stored('yugioh/LOB/001-UR.jpg'));
        self::assertSame([$this->printingId($card, 'SCR')], $this->withoutImage($set));
        self::assertFalse($this->retryable($set, '2026-12-19 04:29:59+00:00'), 'the missing rarity carries a fresh attempt');
        self::assertTrue($this->retryable($set, '2026-12-19 04:30:01+00:00'));
    }

    public function test_a_failed_conversion_is_attempted_and_the_next_rarity_is_still_processed(): void
    {
        $set = $this->set('LOB');
        $card = $this->card($set, '001', 'Dark Magician', ['UR', 'SR']);
        $this->answers['Dark Magician'] = ['UR' => 'https://img.yugipedia.com/ur.png', 'SR' => 'https://img.yugipedia.com/sr.png'];
        $this->converter->unreadable = [FakeImageFetcher::bytesFor('https://img.yugipedia.com/ur.png')];

        $this->process($set);

        self::assertSame([$this->printingId($card, 'SR') => 'yugioh/LOB/001-SR.jpg'], $this->printingImages->imageKeysOfSet($set->id()));
        self::assertSame([[
            'level' => 'warning',
            'message' => 'Catalog printing image download failed ({number} {rarity}): {reason}',
            'context' => ['set' => $set->id()->toString(), 'number' => '001', 'rarity' => 'UR', 'reason' => 'unreadable image'],
        ]], $this->logger->entries);
        self::assertSame([$this->printingId($card, 'UR')], $this->withoutImage($set));
        self::assertFalse($this->retryable($set, self::NOW), 'the failed rarity carries an attempt');
    }

    public function test_a_failed_fetch_is_attempted_and_the_job_goes_on(): void
    {
        $set = $this->set('LOB');
        $first = $this->card($set, '001', 'Card A', ['C']);
        $second = $this->card($set, '002', 'Card B', ['C']);
        $this->answers['Card A'] = ['C' => 'https://img.yugipedia.com/a.png'];
        $this->answers['Card B'] = ['C' => 'https://img.yugipedia.com/b.png'];
        $this->fetcher->failing = ['https://img.yugipedia.com/a.png'];

        $this->process($set);

        self::assertSame([$this->printingId($second, 'C') => 'yugioh/LOB/002-C.jpg'], $this->printingImages->imageKeysOfSet($set->id()));
        self::assertSame([$this->printingId($first, 'C')], $this->withoutImage($set));
    }

    public function test_a_source_failure_notes_the_printings_of_that_card_and_the_next_card_is_processed(): void
    {
        $set = $this->set('LOB');
        $this->card($set, '001', 'Card A', ['C']);
        $second = $this->card($set, '002', 'Card B', ['C']);
        $this->answers['Card A'] = new ImageUnavailable('yugipedia down');
        $this->answers['Card B'] = ['C' => 'https://img.yugipedia.com/b.png'];

        $this->process($set);

        self::assertCount(2, $this->asked);
        self::assertSame([$this->printingId($second, 'C') => 'yugioh/LOB/002-C.jpg'], $this->printingImages->imageKeysOfSet($set->id()));
        self::assertSame(['Catalog printing images lookup failed ({number}): {reason}'], array_column($this->logger->warnings(), 'message'));
        self::assertFalse($this->retryable($set, self::NOW), 'the first card carries an attempt');
    }

    public function test_only_the_printings_without_image_are_asked_for(): void
    {
        $set = $this->set('LOB');
        $card = $this->card($set, '001', 'Card A', ['C', 'R']);
        $this->printingImages->attach(PrintingId::fromString($this->printingId($card, 'C')), 'yugioh/LOB/001-C.jpg');
        $this->answers['Card A'] = ['R' => 'https://img.yugipedia.com/r.png'];

        $this->process($set);

        self::assertSame([['LOB', 'Card A', ['R']]], $this->asked);
        $this->asked = [];

        $this->process($set);

        self::assertSame([], $this->asked, 'a complete card is not asked for');
    }

    public function test_a_game_without_printing_images_is_left_alone(): void
    {
        $set = $this->set('LOB', 'magic');
        $this->card($set, '001', 'Card A', ['C']);

        $this->process($set, withSource: false);

        self::assertSame([], $this->fetcher->fetched);
        self::assertSame([], $this->logger->entries);
        self::assertTrue($this->retryable($set, self::NOW), 'no attempt recorded');
    }

    public function test_a_set_code_unfit_for_a_path_downloads_nothing_and_notes_the_attempts(): void
    {
        $set = $this->set('SD.1');
        $this->card($set, '001', 'Card A', ['C']);

        $this->process($set);

        self::assertSame([], $this->asked);
        self::assertSame(['Catalog set code unfit for an image path'], array_column($this->logger->warnings(), 'message'));
        self::assertFalse($this->retryable($set, self::NOW));
    }

    public function test_unknown_set_is_refused(): void
    {
        $this->expectException(SetNotFound::class);

        $this->handler()(new DownloadPrintingImages(SetId::generate()->toString()));
    }

    /**
     * Called by the source double.
     *
     * @param list<RarityCode> $rarities
     *
     * @return array<string, string>
     */
    public function answer(string $setCode, string $englishName, array $rarities): array
    {
        $this->asked[] = [$setCode, $englishName, array_map(static fn (RarityCode $r): string => $r->toString(), $rarities)];
        $answer = $this->answers[$englishName] ?? [];
        if ($answer instanceof \Throwable) {
            throw $answer;
        }

        return $answer;
    }

    private function process(Set $set, bool $withSource = true): void
    {
        $this->handler($withSource, $set->game()->toString())(new DownloadPrintingImages($set->id()->toString()));
    }

    private function handler(bool $withSource = true, string $game = 'yugioh'): DownloadPrintingImagesHandler
    {
        $source = new class($this) implements PrintingImageSource {
            public function __construct(private readonly DownloadPrintingImagesHandlerTest $test)
            {
            }

            public function imageUrls(string $setCode, string $englishName, array $rarities): array
            {
                return $this->test->answer($setCode, $englishName, $rarities);
            }
        };

        return new DownloadPrintingImagesHandler(
            new TaggedGameRegistry([new FakeGameModule(code: $game, printingImages: $withSource ? $source : null)]),
            $this->sets,
            $this->cards,
            $this->printingImages,
            $this->storage,
            $this->fetcher,
            $this->converter,
            $this->logger,
            new FrozenClock(self::NOW),
            $this->onDemand,
        );
    }

    private function set(string $code, string $game = 'yugioh'): Set
    {
        $set = Set::list(SetId::generate(), GameCode::fromString($game), $code, $code, null, 10, $code, new \DateTimeImmutable('2026-01-01 00:00:00+00:00'));
        $this->sets->seed($set);

        return $set;
    }

    /** @param list<string> $rarities */
    private function card(Set $set, string $number, string $name, array $rarities): Card
    {
        $card = Card::create(CardId::generate(), $set->id(), $number, LocalizedNames::fromArray(['en' => $name]), [], $number);
        foreach ($rarities as $rarity) {
            $card->addPrinting(RarityCode::fromString($rarity), Finish::Normal);
        }
        $this->cards->seed($card);

        return $card;
    }

    private function printingId(Card $card, string $rarity): string
    {
        foreach ($card->printings() as $printing) {
            if ($rarity === $printing->rarity()->toString()) {
                return $printing->id()->toString();
            }
        }

        throw new \LogicException('no such printing');
    }

    /** @return list<string> */
    private function withoutImage(Set $set): array
    {
        return array_map(static fn (PrintingId $id): string => $id->toString(), $this->printingImages->printingsWithoutImage($set->id()));
    }

    /** Whether the set would be queued again by a refresh whose 7-day cutoff is $staleBefore. */
    private function retryable(Set $set, string $staleBefore): bool
    {
        return [] !== $this->printingImages->setIdsWithMissingPrintingImages([$set->id()], new \DateTimeImmutable($staleBefore));
    }

    private function stored(string $key): string
    {
        $path = $this->storage->absolutePath($key);
        self::assertNotNull($path);

        return (string) file_get_contents($path);
    }
}

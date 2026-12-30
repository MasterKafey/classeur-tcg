<?php

declare(strict_types=1);

namespace App\Catalog\Application\Command;

use App\Catalog\Application\Exception\ImageUnavailable;
use App\Catalog\Application\Identifiers;
use App\Catalog\Application\Port\CatalogLogger;
use App\Catalog\Application\Port\GameRegistry;
use App\Catalog\Application\Port\ImageConverter;
use App\Catalog\Application\Port\ImageFetcher;
use App\Catalog\Application\Port\ImageStorage;
use App\Catalog\Application\Port\OnDemandSetSources;
use App\Catalog\Application\Port\PrintingImageRepository;
use App\Catalog\Domain\Exception\InvalidImageKey;
use App\Catalog\Domain\ImageFileName;
use App\Catalog\Domain\Port\CardRepository;
use App\Catalog\Domain\Port\SetRepository;
use App\Catalog\Domain\Printing;
use App\Catalog\Domain\PrintingId;
use App\Shared\Application\CommandHandler;
use App\Shared\Domain\Clock;

/**
 * Downloads the image of every printing (one rarity of a card) of a set that has none stored yet, into
 * "<game>/<CODE>/<file name>-<RARITY>.jpg", re-encoded as a JPEG of at most MAX_WIDTH pixels.
 * The game's source is asked once per card, for the rarities still missing. A rarity it does not know, an image
 * that cannot be fetched or read, a card without English name: the attempt is recorded on the printing and the
 * others go on. Like DownloadSetImages, nothing retries right away: RefreshTrackedSets queues this job again for the
 * followed ready sets with a printing without image whose attempt is a week old or missing, and the job itself
 * tries every printing without image (which is what a forced synchronisation relies on).
 *
 * A set added on demand asks its own source, by number (the game's source does not know the set).
 */
final readonly class DownloadPrintingImagesHandler implements CommandHandler
{
    public const MAX_WIDTH = 420;

    private const SET_CODE = '/\A[A-Z0-9-]{1,12}\z/';

    public function __construct(
        private GameRegistry $games,
        private SetRepository $sets,
        private CardRepository $cards,
        private PrintingImageRepository $printingImages,
        private ImageStorage $storage,
        private ImageFetcher $fetcher,
        private ImageConverter $converter,
        private CatalogLogger $logger,
        private Clock $clock,
        private ?OnDemandSetSources $onDemandSources = null,
    ) {
    }

    public function __invoke(DownloadPrintingImages $command): void
    {
        $set = $this->sets->get(Identifiers::setId($command->setId));
        $setId = $set->id()->toString();
        $onDemand = $set->comesFromGameSource() ? null : $this->onDemandSources?->of($set->game(), $set->origin());
        $source = $set->comesFromGameSource() ? $this->games->get($set->game())->printingImages() : null;
        if (null === $source && null === $onDemand) {
            return;
        }

        $missing = array_fill_keys(array_map(static fn (PrintingId $id): string => $id->toString(), $this->printingImages->printingsWithoutImage($set->id())), true);
        if ([] === $missing) {
            return;
        }

        $fitForPath = 1 === preg_match(self::SET_CODE, $set->imageFolder());
        if (!$fitForPath) {
            $this->logger->warning('Catalog set code unfit for an image path', ['set' => $setId, 'code' => $set->code()]);
        }
        $directory = $set->game()->toString().'/'.$set->imageFolder().'/';

        foreach ($this->cards->ofSet($set->id()) as $card) {
            $pending = array_values(array_filter($card->printings(), static fn (Printing $p): bool => isset($missing[$p->id()->toString()])));
            if ([] === $pending) {
                continue;
            }
            $englishName = $card->names()->get('en');
            if (!$fitForPath || (null !== $source && null === $englishName)) {
                $this->recordAttempts($pending);
                continue;
            }

            $rarities = [];
            foreach ($pending as $printing) {
                $rarities[$printing->rarity()->toString()] = $printing->rarity();
            }
            try {
                if (null !== $source) {
                    $urls = $source->imageUrls($set->code(), (string) $englishName, array_values($rarities));
                } else {
                    $urls = $onDemand->imageUrls($set->sourceRef(), $card->number());
                }
            } catch (ImageUnavailable $e) {
                $this->logger->warning('Catalog printing images lookup failed ({number}): {reason}', ['set' => $setId, 'number' => $card->number(), 'reason' => $e->getMessage()]);
                $this->recordAttempts($pending);
                continue;
            }

            foreach ($rarities as $code => $rarity) {
                $forRarity = array_values(array_filter($pending, static fn (Printing $p): bool => $p->rarity()->equals($rarity)));
                if (!isset($urls[$code])) {
                    $this->recordAttempts($forRarity);
                    continue;
                }
                $key = $directory.ImageFileName::forNumber($card->number()).'-'.$code.'.jpg';
                try {
                    $this->store($key, $urls[$code]);
                } catch (ImageUnavailable|InvalidImageKey $e) {
                    $this->logger->warning('Catalog printing image download failed ({number} {rarity}): {reason}', ['set' => $setId, 'number' => $card->number(), 'rarity' => $code, 'reason' => $e->getMessage()]);
                    $this->recordAttempts($forRarity);
                    continue;
                }
                foreach ($forRarity as $printing) {
                    $this->printingImages->attach($printing->id(), $key);
                }
            }
        }
    }

    /**
     * @throws ImageUnavailable
     * @throws InvalidImageKey
     */
    private function store(string $key, string $url): void
    {
        if ($this->storage->exists($key)) {
            return;
        }
        $this->storage->put($key, $this->converter->toJpeg($this->fetcher->fetchAny($url), self::MAX_WIDTH));
    }

    /**
     * @param list<Printing> $printings
     */
    private function recordAttempts(array $printings): void
    {
        $now = $this->clock->now();
        foreach ($printings as $printing) {
            $this->printingImages->recordAttempt($printing->id(), $now);
        }
    }
}

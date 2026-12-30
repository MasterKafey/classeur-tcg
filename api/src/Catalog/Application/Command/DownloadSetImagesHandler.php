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
use App\Catalog\Domain\Card;
use App\Catalog\Domain\ImageFileName;
use App\Catalog\Domain\Port\CardRepository;
use App\Catalog\Domain\Port\SetRepository;
use App\Catalog\Domain\Set;
use App\Shared\Application\CommandHandler;
use App\Shared\Domain\Clock;

/**
 * Downloads the image of every card of a set that has none stored yet, into "<game>/<CODE>/<file name>.jpg".
 * A JPEG is stored byte for byte; any other accepted format is converted to a JPEG at most MAX_WIDTH wide.
 * A failed image is logged, its attempt is recorded on the card and the others go on. Nothing retries it right away:
 * RefreshTrackedSets queues this job again for each followed ready set that still has a card without image, but
 * leaves the cards whose attempt is less than a week old (which also covers a job lost or ended in the failed
 * transport, e.g. when the storage throws). The job itself tries every card without image, whatever its last
 * attempt: that is what makes a forced synchronisation retry them.
 *
 * A set added on demand takes its images from its own source, by number: the image of the card's first rarity
 * (the most common one), else of any rarity.
 */
final readonly class DownloadSetImagesHandler implements CommandHandler
{
    public const MAX_WIDTH = 600;
    private const SET_CODE = '/\A[A-Z0-9-]{1,12}\z/';

    public function __construct(
        private GameRegistry $games,
        private SetRepository $sets,
        private CardRepository $cards,
        private ImageStorage $storage,
        private ImageFetcher $fetcher,
        private ImageConverter $converter,
        private CatalogLogger $logger,
        private Clock $clock,
        private ?OnDemandSetSources $onDemandSources = null,
    ) {
    }

    public function __invoke(DownloadSetImages $command): void
    {
        $set = $this->sets->get(Identifiers::setId($command->setId));
        $setId = $set->id()->toString();
        if (1 !== preg_match(self::SET_CODE, $set->imageFolder())) {
            $this->logger->warning('Catalog set code unfit for an image path', ['set' => $setId, 'code' => $set->code()]);
            foreach ($this->cards->ofSet($set->id()) as $card) {
                if (null === $card->imageKey()) {
                    $this->recordFailedAttempt($card);
                }
            }

            return;
        }
        $source = $set->comesFromGameSource() ? $this->games->get($set->game())->source() : null;
        $directory = $set->game()->toString().'/'.$set->imageFolder().'/';

        foreach ($this->cards->ofSet($set->id()) as $card) {
            $key = $directory.ImageFileName::forNumber($card->number()).'.jpg';
            if (!$this->storage->exists($key)) {
                try {
                    $url = null === $source ? $this->onDemandImageUrl($set, $card) : $source->imageUrl($card->sourceCardId());
                    $bytes = $this->fetcher->fetch($url);
                    $this->storage->put($key, $this->converter->ensureJpeg($bytes, self::MAX_WIDTH));
                } catch (ImageUnavailable $e) {
                    $this->logger->warning('Catalog card image download failed', ['set' => $setId, 'number' => $card->number(), 'reason' => $e->getMessage()]);
                    $this->recordFailedAttempt($card);
                    continue;
                }
            } elseif ($key === $card->imageKey()) {
                continue;
            }

            $card->attachImage($key);
            $this->cards->save($card);
        }
    }

    /**
     * @throws ImageUnavailable
     */
    private function onDemandImageUrl(Set $set, Card $card): string
    {
        $source = $this->onDemandSources?->of($set->game(), $set->origin()) ?? throw new ImageUnavailable('no source for this set');
        $urls = $source->imageUrls($set->sourceRef(), $card->number());
        foreach ($card->printings() as $printing) {
            if (isset($urls[$printing->rarity()->toString()])) {
                return $urls[$printing->rarity()->toString()];
            }
        }

        return array_values($urls)[0] ?? throw new ImageUnavailable('no image of this card');
    }

    private function recordFailedAttempt(Card $card): void
    {
        $card->recordImageAttempt($this->clock->now());
        $this->cards->save($card);
    }
}

<?php

declare(strict_types=1);

namespace App\Catalog\Application\Command;

use App\Catalog\Application\Exception\ImageUnavailable;
use App\Catalog\Application\Identifiers;
use App\Catalog\Application\Port\CatalogLogger;
use App\Catalog\Application\Port\GameRegistry;
use App\Catalog\Application\Port\ImageFetcher;
use App\Catalog\Application\Port\ImageStorage;
use App\Catalog\Domain\Port\CardRepository;
use App\Catalog\Domain\Port\SetRepository;
use App\Shared\Application\CommandHandler;

/**
 * Downloads the image of every card of a set that has none stored yet, into "<game>/<CODE>/<number>.jpg".
 * A failed image is logged and the others go on. Nothing retries it right away: RefreshTrackedSets queues this job
 * again every day for each followed ready set that still has a card without image (which also covers a job lost
 * or ended in the failed transport, e.g. when the storage throws).
 */
final readonly class DownloadSetImagesHandler implements CommandHandler
{
    private const SET_CODE = '/\A[A-Z0-9-]{1,12}\z/';
    private const FILE_NAME = '/\A[A-Za-z0-9-]{1,10}\z/';

    public function __construct(
        private GameRegistry $games,
        private SetRepository $sets,
        private CardRepository $cards,
        private ImageStorage $storage,
        private ImageFetcher $fetcher,
        private CatalogLogger $logger,
    ) {
    }

    public function __invoke(DownloadSetImages $command): void
    {
        $set = $this->sets->get(Identifiers::setId($command->setId));
        $setId = $set->id()->toString();
        if (1 !== preg_match(self::SET_CODE, $set->code())) {
            $this->logger->warning('Catalog set code unfit for an image path', ['set' => $setId, 'code' => $set->code()]);

            return;
        }
        $source = $this->games->get($set->game())->source();
        $directory = $set->game()->toString().'/'.$set->code().'/';

        foreach ($this->cards->ofSet($set->id()) as $card) {
            if (1 !== preg_match(self::FILE_NAME, $card->number())) {
                $this->logger->warning('Catalog card number unfit for an image file name', ['set' => $setId, 'number' => $card->number()]);
                continue;
            }

            $key = $directory.$card->number().'.jpg';
            if (!$this->storage->exists($key)) {
                try {
                    $this->storage->put($key, $this->fetcher->fetch($source->imageUrl($card->sourceCardId())));
                } catch (ImageUnavailable $e) {
                    $this->logger->warning('Catalog card image download failed', ['set' => $setId, 'number' => $card->number(), 'reason' => $e->getMessage()]);
                    continue;
                }
            } elseif ($key === $card->imageKey()) {
                continue;
            }

            $card->attachImage($key);
            $this->cards->save($card);
        }
    }
}

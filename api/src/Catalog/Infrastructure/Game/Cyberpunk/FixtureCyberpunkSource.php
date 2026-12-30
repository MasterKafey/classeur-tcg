<?php

declare(strict_types=1);

namespace App\Catalog\Infrastructure\Game\Cyberpunk;

use App\Catalog\Domain\Exception\InvalidSourceData;
use App\Catalog\Domain\Port\CatalogSource;
use App\Catalog\Domain\Port\SourceCard;
use App\Catalog\Domain\Port\SourceSet;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

/**
 * Synthetic Cyberpunk TCG source (CYBERPUNK_CATALOG_SOURCE=fixture): invented cards in the format of the Deckodex
 * responses (sets.json and cards.json), read like the real ones, every card standing in with the same placeholder
 * image. Never touches the network.
 */
final readonly class FixtureCyberpunkSource implements CatalogSource
{
    public function __construct(
        private string $directory,
        private CyberpunkRules $rules,
        private LoggerInterface $logger = new NullLogger(),
    ) {
    }

    public function listSets(): array
    {
        return $this->catalog()->sets($this->read('sets.json'), $this->logger);
    }

    public function fetchSet(SourceSet|string $sourceRef, string $code): array
    {
        return $this->catalog()->cardsOf($sourceRef instanceof SourceSet ? $sourceRef->sourceRef : $sourceRef);
    }

    /** It stands for Deckodex, whose set codes never change. */
    public function hasStableSetRefs(): bool
    {
        return true;
    }

    public function imageUrl(SourceCard|string $sourceCardId): string
    {
        return 'file://'.$this->directory.'/placeholder.webp';
    }

    private function catalog(): DeckodexCatalog
    {
        return DeckodexCatalog::fromCards($this->read('cards.json'), $this->rules, $this->logger);
    }

    /** @return array<mixed> */
    private function read(string $file): array
    {
        $content = file_get_contents($this->directory.'/'.$file);
        if (false === $content) {
            throw new InvalidSourceData();
        }

        try {
            $data = json_decode($content, true, 512, \JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw new InvalidSourceData(previous: $e);
        }
        if (!\is_array($data)) {
            throw new InvalidSourceData();
        }

        return $data;
    }
}

<?php

declare(strict_types=1);

namespace App\Tests\Catalog;

use App\Catalog\Domain\Port\CatalogSource;
use App\Catalog\Domain\Port\SourceCard;
use App\Catalog\Domain\Port\SourceSet;

/**
 * Source whose answers are set by the test. A failure, when set, is thrown by every call that reads data.
 */
final class FakeCatalogSource implements CatalogSource
{
    public const IMAGE_BASE = 'https://images.example.test/cards/';

    /** @var list<SourceSet> */
    public array $sets = [];

    /** @var array<string, list<SourceCard>> source ref => cards */
    public array $cards = [];

    public ?\Throwable $failure = null;

    /** What hasStableSetRefs() answers: false, as Yu-Gi-Oh!, unless the test says otherwise. */
    public bool $stableSetRefs = false;

    /** @var list<array{string, string}> source ref and code of each fetchSet() call */
    public array $fetched = [];

    public function listSets(): array
    {
        if (null !== $this->failure) {
            throw $this->failure;
        }

        return $this->sets;
    }

    public function fetchSet(SourceSet|string $sourceRef, string $code): array
    {
        $ref = $sourceRef instanceof SourceSet ? $sourceRef->sourceRef : $sourceRef;
        $this->fetched[] = [$ref, $code];
        if (null !== $this->failure) {
            throw $this->failure;
        }

        return $this->cards[$ref] ?? [];
    }

    public function hasStableSetRefs(): bool
    {
        return $this->stableSetRefs;
    }

    public function imageUrl(SourceCard|string $sourceCardId): string
    {
        $id = $sourceCardId instanceof SourceCard ? $sourceCardId->sourceCardId : $sourceCardId;

        return self::IMAGE_BASE.$id.'.jpg';
    }
}

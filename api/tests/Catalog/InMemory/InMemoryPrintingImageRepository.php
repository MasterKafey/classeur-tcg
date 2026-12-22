<?php

declare(strict_types=1);

namespace App\Tests\Catalog\InMemory;

use App\Catalog\Application\Port\PrintingImageRepository;
use App\Catalog\Domain\Port\CardRepository;
use App\Catalog\Domain\PrintingId;
use App\Catalog\Domain\SetId;

final class InMemoryPrintingImageRepository implements PrintingImageRepository
{
    /** @var array<string, string> */
    private array $keys = [];

    /** @var array<string, \DateTimeImmutable> */
    private array $attempts = [];

    /** The cards tell which printings belong to a set. */
    public function __construct(private readonly CardRepository $cards)
    {
    }

    #[\Override]
    public function attach(PrintingId $id, string $imageKey): void
    {
        $this->keys[$id->toString()] = $imageKey;
        unset($this->attempts[$id->toString()]);
    }

    #[\Override]
    public function recordAttempt(PrintingId $id, \DateTimeImmutable $at): void
    {
        $this->attempts[$id->toString()] = $at;
    }

    #[\Override]
    public function imageKeysOfSet(SetId $set): array
    {
        $keys = [];
        foreach ($this->printingIds($set) as $id) {
            if (isset($this->keys[$id])) {
                $keys[$id] = $this->keys[$id];
            }
        }

        return $keys;
    }

    #[\Override]
    public function printingsWithoutImage(SetId $set): array
    {
        return array_map(PrintingId::fromString(...), array_values(array_filter($this->printingIds($set), fn (string $id): bool => !isset($this->keys[$id]))));
    }

    #[\Override]
    public function setIdsWithMissingPrintingImages(array $sets, \DateTimeImmutable $staleBefore): array
    {
        return array_values(array_filter($sets, function (SetId $set) use ($staleBefore): bool {
            foreach ($this->printingIds($set) as $id) {
                if (!isset($this->keys[$id]) && (!isset($this->attempts[$id]) || $this->attempts[$id] < $staleBefore)) {
                    return true;
                }
            }

            return false;
        }));
    }

    /**
     * @return list<string>
     */
    private function printingIds(SetId $set): array
    {
        $ids = [];
        foreach ($this->cards->ofSet($set) as $card) {
            foreach ($card->printings() as $printing) {
                $ids[] = $printing->id()->toString();
            }
        }

        return $ids;
    }
}

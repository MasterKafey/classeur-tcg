<?php

declare(strict_types=1);

namespace App\Catalog\Application\Query;

use App\Catalog\Domain\Set;

/**
 * Read model of a set for the administration.
 */
final readonly class AdminSetView
{
    public function __construct(
        public string $id,
        public string $code,
        public string $name,
        /** Y-m-d */
        public ?string $releaseDate,
        /** listed | queued | syncing | ready | failed */
        public string $status,
        public bool $enabledByAdmin,
        /** People following the set (rows of catalog_set_demand). */
        public int $followers,
        /** ATOM */
        public ?string $contentSyncedAt,
        public ?string $syncError,
    ) {
    }

    public static function fromSet(Set $set, int $followers): self
    {
        return new self(
            $set->id()->toString(),
            $set->code(),
            $set->name(),
            $set->releaseDate()?->format('Y-m-d'),
            $set->status()->value,
            $set->enabledByAdmin(),
            $followers,
            $set->contentSyncedAt()?->format(\DATE_ATOM),
            $set->syncError()?->value,
        );
    }
}

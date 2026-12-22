<?php

declare(strict_types=1);

namespace App\Tests\Catalog;

use App\Catalog\Application\Port\QuickEntryContents;
use App\Catalog\Application\Query\QuickEntryContent;
use App\Catalog\Domain\SetId;

/** Keeps nothing and remembers which sets were forgotten. */
final class SpyQuickEntryContents implements QuickEntryContents
{
    /** @var list<string> */
    public array $forgotten = [];

    #[\Override]
    public function of(SetId $set): QuickEntryContent
    {
        return new QuickEntryContent([], []);
    }

    #[\Override]
    public function forget(SetId $set): void
    {
        $this->forgotten[] = $set->toString();
    }
}

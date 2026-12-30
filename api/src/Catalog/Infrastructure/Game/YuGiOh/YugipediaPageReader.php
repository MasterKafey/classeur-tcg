<?php

declare(strict_types=1);

namespace App\Catalog\Infrastructure\Game\YuGiOh;

use App\Catalog\Domain\Exception\CatalogSourceUnavailable;

/**
 * Reads the wikitext of Yugipedia pages, redirects followed: the live wiki (YugipediaPages) or a recorded answer
 * (FixtureYugipediaPages).
 */
interface YugipediaPageReader
{
    /**
     * @param list<string> $titles
     *
     * @return array<string, YugipediaPage> the pages found, keyed by the title asked, in the order asked
     *
     * @throws CatalogSourceUnavailable when Yugipedia cannot be read
     */
    public function fetch(array $titles): array;
}

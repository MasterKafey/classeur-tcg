<?php

declare(strict_types=1);

namespace App\Catalog\Infrastructure\Game\YuGiOh;

/** A page of Yugipedia: its title once redirects are followed, and its wikitext. */
final readonly class YugipediaPage
{
    public function __construct(
        public string $title,
        public string $wikitext,
    ) {
    }
}

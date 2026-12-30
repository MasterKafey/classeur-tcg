<?php

declare(strict_types=1);

namespace App\Catalog\Infrastructure\Game\YuGiOh;

use App\Catalog\Domain\Exception\CatalogSourceUnavailable;
use App\Catalog\Domain\Port\RegionalCodeSource;
use App\Catalog\Domain\Port\RegionalSetCodes;
use App\Catalog\Domain\RegionalCodes;
use App\Catalog\Domain\RegionalNumbering;

/**
 * Synthetic regional codes (CATALOG_SOURCE=fixture), read from regional-codes.json: DEMO1 is "DMF" in French, with
 * its own French numbering. Never touches the network.
 */
final readonly class FixtureRegionalCodeSource implements RegionalCodeSource
{
    public function __construct(
        private string $directory,
    ) {
    }

    public function find(array $sets): array
    {
        $content = @file_get_contents($this->directory.'/regional-codes.json');
        if (false === $content) {
            throw new CatalogSourceUnavailable('unreadable fixture');
        }
        try {
            $entries = json_decode($content, true, 512, \JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw new CatalogSourceUnavailable('invalid fixture', previous: $e);
        }

        $found = [];
        foreach (array_keys($sets) as $code) {
            $entry = \is_array($entries) ? ($entries[(string) $code] ?? null) : null;
            if (!\is_array($entry)) {
                continue;
            }
            /** @var array<string, string> $codes */
            $codes = \is_array($entry['codes'] ?? null) ? $entry['codes'] : [];
            /** @var array<string, array<string, string>> $numbering */
            $numbering = \is_array($entry['numbering'] ?? null) ? $entry['numbering'] : [];
            $found[(string) $code] = new RegionalSetCodes(RegionalCodes::fromArray($codes), RegionalNumbering::fromArray($numbering));
        }

        return $found;
    }
}

<?php

declare(strict_types=1);

namespace App\Tests\Pricing\InMemory;

use App\Pricing\Domain\Port\SetMarketLinkRepository;
use App\Pricing\Domain\SetMarketLink;

final class InMemorySetMarketLinkRepository implements SetMarketLinkRepository
{
    /** @var array<string, array<string, SetMarketLink>> set => edition ('' for the main group) => link */
    private array $links = [];

    #[\Override]
    public function get(string $setId, ?string $edition = null): ?SetMarketLink
    {
        return $this->links[strtolower($setId)][strtolower($edition ?? '')] ?? null;
    }

    #[\Override]
    public function ofSet(string $setId): array
    {
        $links = $this->links[strtolower($setId)] ?? [];
        ksort($links, \SORT_STRING);

        return array_values($links);
    }

    #[\Override]
    public function remove(string $setId, ?string $edition = null): void
    {
        unset($this->links[strtolower($setId)][strtolower($edition ?? '')]);
    }

    #[\Override]
    public function save(SetMarketLink $link): void
    {
        $this->links[$link->setId()][$link->edition() ?? ''] = $link;
    }
}

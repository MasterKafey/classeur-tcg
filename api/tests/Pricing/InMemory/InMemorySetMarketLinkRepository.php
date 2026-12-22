<?php

declare(strict_types=1);

namespace App\Tests\Pricing\InMemory;

use App\Pricing\Domain\Port\SetMarketLinkRepository;
use App\Pricing\Domain\SetMarketLink;

final class InMemorySetMarketLinkRepository implements SetMarketLinkRepository
{
    /** @var array<string, SetMarketLink> */
    private array $links = [];

    #[\Override]
    public function get(string $setId): ?SetMarketLink
    {
        return $this->links[strtolower($setId)] ?? null;
    }

    #[\Override]
    public function remove(string $setId): void
    {
        unset($this->links[strtolower($setId)]);
    }

    #[\Override]
    public function save(SetMarketLink $link): void
    {
        $this->links[$link->setId()] = $link;
    }
}

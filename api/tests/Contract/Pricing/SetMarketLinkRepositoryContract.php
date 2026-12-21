<?php

declare(strict_types=1);

namespace App\Tests\Contract\Pricing;

use App\Pricing\Domain\MappingOrigin;
use App\Pricing\Domain\Port\SetMarketLinkRepository;
use App\Pricing\Domain\SetMarketLink;

/**
 * Behaviour every SetMarketLinkRepository implementation must honour (in-memory and DBAL alike).
 */
trait SetMarketLinkRepositoryContract
{
    private const LINK_SET = '0199aaaa-bbbb-7ccc-8ddd-000000000001';

    abstract protected function links(): SetMarketLinkRepository;

    public function test_a_link_is_saved_then_replaced(): void
    {
        $repository = $this->links();
        self::assertNull($repository->get(self::LINK_SET));

        $repository->save(SetMarketLink::heuristic(self::LINK_SET, 10));
        $repository->save(SetMarketLink::manual(self::LINK_SET, 20));

        $link = $repository->get(self::LINK_SET);
        self::assertNotNull($link);
        self::assertSame(self::LINK_SET, $link->setId());
        self::assertSame(20, $link->expansionId());
        self::assertSame(MappingOrigin::Manual, $link->origin());
    }

    public function test_a_link_is_removed_and_removing_an_absent_one_is_harmless(): void
    {
        $repository = $this->links();
        $repository->save(SetMarketLink::heuristic(self::LINK_SET, 10));

        $repository->remove(self::LINK_SET);
        $repository->remove(self::LINK_SET);

        self::assertNull($repository->get(self::LINK_SET));
    }
}

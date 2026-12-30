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

    public function test_a_main_link_and_an_edition_link_of_the_same_set_coexist(): void
    {
        $repository = $this->links();
        $repository->save(SetMarketLink::heuristic(self::LINK_SET, 10));
        $repository->save(SetMarketLink::manual(self::LINK_SET, 20, 'beta'));

        self::assertEquals(SetMarketLink::heuristic(self::LINK_SET, 10), $repository->get(self::LINK_SET));
        self::assertEquals(SetMarketLink::manual(self::LINK_SET, 20, 'beta'), $repository->get(self::LINK_SET, 'beta'));
        self::assertNull($repository->get(self::LINK_SET, 'gamma'));
    }

    public function test_removing_an_edition_link_keeps_the_main_one_and_the_other_way_round(): void
    {
        $repository = $this->links();
        $repository->save(SetMarketLink::heuristic(self::LINK_SET, 10));
        $repository->save(SetMarketLink::heuristic(self::LINK_SET, 20, 'beta'));

        $repository->remove(self::LINK_SET, 'beta');
        self::assertNull($repository->get(self::LINK_SET, 'beta'));
        self::assertEquals(SetMarketLink::heuristic(self::LINK_SET, 10), $repository->get(self::LINK_SET));

        $repository->save(SetMarketLink::heuristic(self::LINK_SET, 20, 'beta'));
        $repository->remove(self::LINK_SET);
        self::assertNull($repository->get(self::LINK_SET));
        self::assertEquals(SetMarketLink::heuristic(self::LINK_SET, 20, 'beta'), $repository->get(self::LINK_SET, 'beta'));
    }

    public function test_the_links_of_a_set_are_the_main_one_then_the_editions_alphabetically(): void
    {
        $repository = $this->links();
        $repository->save(SetMarketLink::heuristic(self::LINK_SET, 30, 'gamma'));
        $repository->save(SetMarketLink::manual(self::LINK_SET, 20, 'beta'));
        $repository->save(SetMarketLink::heuristic(self::LINK_SET, 10));
        $repository->save(SetMarketLink::heuristic('0199aaaa-bbbb-7ccc-8ddd-000000000002', 40));

        self::assertEquals(
            [SetMarketLink::heuristic(self::LINK_SET, 10), SetMarketLink::manual(self::LINK_SET, 20, 'beta'), SetMarketLink::heuristic(self::LINK_SET, 30, 'gamma')],
            $repository->ofSet(strtoupper(self::LINK_SET)),
        );
        self::assertSame([], $repository->ofSet('0199aaaa-bbbb-7ccc-8ddd-000000000003'));
    }
}

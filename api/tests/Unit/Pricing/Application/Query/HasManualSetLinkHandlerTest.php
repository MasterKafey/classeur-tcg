<?php

declare(strict_types=1);

namespace App\Tests\Unit\Pricing\Application\Query;

use App\Pricing\Application\Query\HasManualSetLink;
use App\Pricing\Application\Query\HasManualSetLinkHandler;
use App\Pricing\Domain\SetMarketLink;
use App\Tests\Pricing\InMemory\InMemorySetMarketLinkRepository;
use PHPUnit\Framework\TestCase;

final class HasManualSetLinkHandlerTest extends TestCase
{
    private const MANUAL = '0190b000-0000-7000-8000-000000000001';
    private const HEURISTIC = '0190b000-0000-7000-8000-000000000002';
    private const NONE = '0190b000-0000-7000-8000-000000000003';

    public function test_only_a_manual_link_counts(): void
    {
        $links = new InMemorySetMarketLinkRepository();
        $links->save(SetMarketLink::manual(self::MANUAL, 9901));
        $links->save(SetMarketLink::heuristic(self::HEURISTIC, 9902));
        $handler = new HasManualSetLinkHandler($links);

        self::assertTrue($handler(new HasManualSetLink(strtoupper(self::MANUAL))));
        self::assertFalse($handler(new HasManualSetLink(self::HEURISTIC)));
        self::assertFalse($handler(new HasManualSetLink(self::NONE)));
    }
}

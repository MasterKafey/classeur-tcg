<?php

declare(strict_types=1);

namespace App\Tests\Unit\Collection\Application\Query;

use App\Collection\Application\Query\GetSetHoldings;
use App\Collection\Application\Query\GetSetHoldingsHandler;
use App\Collection\Application\Query\HoldingView;
use App\Collection\Domain\Holding;
use App\Collection\Domain\Language;
use App\Tests\Collection\CollectionCatalogFixture as Catalog;
use App\Tests\Collection\InMemory\InMemoryHoldingRepository;
use PHPUnit\Framework\TestCase;

final class GetSetHoldingsHandlerTest extends TestCase
{
    private const ALICE = '0190a000-0000-7000-8000-000000000001';
    private const BOB = '0190a000-0000-7000-8000-000000000002';

    public function test_only_the_users_positive_holdings_of_the_set(): void
    {
        $holdings = new InMemoryHoldingRepository();
        $hold = static function (string $userId, string $printingId, Language $language, string $setId, int $quantity) use ($holdings): void {
            $holding = Holding::open($userId, $printingId, $language, Catalog::CARD_1, $setId, new \DateTimeImmutable());
            if ($quantity > 0) {
                $holding->apply($quantity, new \DateTimeImmutable());
            }
            $holdings->save($holding);
        };
        $hold(self::ALICE, Catalog::P1_C, Language::French, Catalog::SET, 2);
        $hold(self::ALICE, Catalog::P1_C, Language::English, Catalog::SET, 1);
        $hold(self::ALICE, Catalog::P1_SR, Language::French, Catalog::SET, 0);
        $hold(self::ALICE, Catalog::OTHER_P1_UR, Language::French, Catalog::OTHER_SET, 5);
        $hold(self::BOB, Catalog::P2_C, Language::French, Catalog::SET, 7);

        $views = (new GetSetHoldingsHandler($holdings))(new GetSetHoldings(self::ALICE, strtoupper(Catalog::SET)));

        self::assertEquals([
            new HoldingView(Catalog::P1_C, 'en', 1),
            new HoldingView(Catalog::P1_C, 'fr', 2),
        ], $views);
    }
}

<?php

declare(strict_types=1);

namespace App\Tests\Unit\Collection\Application\Query;

use App\Collection\Application\Query\CollectionValueView;
use App\Collection\Application\Query\GetCollectionValue;
use App\Collection\Application\Query\GetCollectionValueHandler;
use App\Collection\Application\Query\SetValueView;
use App\Collection\Domain\Holding;
use App\Collection\Domain\Language;
use App\Pricing\Application\Query\GetLatestPrices;
use App\Pricing\Application\Query\PriceView;
use App\Tests\Collection\CollectionCatalogFixture as Catalog;
use App\Tests\Collection\InMemory\InMemoryHoldingRepository;
use App\Tests\Collection\StubPricingQueryBus;
use PHPUnit\Framework\TestCase;

final class GetCollectionValueHandlerTest extends TestCase
{
    private const ALICE = '0190a000-0000-7000-8000-000000000001';
    private const BOB = '0190a000-0000-7000-8000-000000000002';

    private InMemoryHoldingRepository $holdings;
    private StubPricingQueryBus $pricing;

    protected function setUp(): void
    {
        $this->holdings = new InMemoryHoldingRepository();
        $this->pricing = new StubPricingQueryBus();
    }

    public function test_languages_are_added_and_the_value_is_quantity_times_reference(): void
    {
        $this->hold(self::ALICE, Catalog::P1_C, Language::French, Catalog::SET, 3);
        $this->hold(self::ALICE, Catalog::P1_C, Language::English, Catalog::SET, 2);
        $this->pricing->addPrice(Catalog::P1_C, $this->price('2026-12-19', 150));

        $view = $this->value(self::ALICE);

        self::assertEquals(new CollectionValueView('2026-12-19', 750, 5, 0, [new SetValueView(Catalog::SET, 750, 5, 0)]), $view);
    }

    public function test_a_printing_without_price_counts_as_unpriced_copies(): void
    {
        $this->hold(self::ALICE, Catalog::P1_C, Language::French, Catalog::SET, 2);
        $this->hold(self::ALICE, Catalog::P2_C, Language::French, Catalog::SET, 4);
        // A price whose reference is null is no price either.
        $this->hold(self::ALICE, Catalog::P1_SR, Language::French, Catalog::SET, 1);
        $this->pricing->addPrice(Catalog::P1_C, $this->price('2026-12-19', 100));
        $this->pricing->addPrice(Catalog::P1_SR, $this->price('2026-12-20', null));

        $view = $this->value(self::ALICE);

        self::assertEquals(new CollectionValueView('2026-12-19', 200, 2, 5, [new SetValueView(Catalog::SET, 200, 2, 5)]), $view);
    }

    public function test_a_holding_at_zero_is_ignored(): void
    {
        $this->hold(self::ALICE, Catalog::P1_C, Language::French, Catalog::SET, 0);
        $this->hold(self::ALICE, Catalog::OTHER_P1_UR, Language::French, Catalog::OTHER_SET, 1);
        $this->pricing->addPrice(Catalog::P1_C, $this->price('2026-12-19', 999));
        $this->pricing->addPrice(Catalog::OTHER_P1_UR, $this->price('2026-12-19', 40));

        $view = $this->value(self::ALICE);

        self::assertEquals(new CollectionValueView('2026-12-19', 40, 1, 0, [new SetValueView(Catalog::OTHER_SET, 40, 1, 0)]), $view);
    }

    public function test_one_entry_per_set_by_set_id_and_price_date_is_the_most_recent_used(): void
    {
        $this->hold(self::ALICE, Catalog::OTHER_P1_UR, Language::French, Catalog::OTHER_SET, 1);
        $this->hold(self::ALICE, Catalog::P1_C, Language::French, Catalog::SET, 2);
        $this->hold(self::ALICE, Catalog::P2_C, Language::French, Catalog::SET, 1);
        $this->pricing->addPrice(Catalog::OTHER_P1_UR, $this->price('2026-12-18', 30));
        $this->pricing->addPrice(Catalog::P1_C, $this->price('2026-12-20', 100));
        $this->pricing->addPrice(Catalog::P2_C, $this->price('2026-12-19', 10));

        $view = $this->value(self::ALICE);

        self::assertEquals(new CollectionValueView('2026-12-20', 240, 4, 0, [
            new SetValueView(Catalog::SET, 210, 3, 0),
            new SetValueView(Catalog::OTHER_SET, 30, 1, 0),
        ]), $view);
    }

    public function test_the_date_of_an_unused_price_is_ignored(): void
    {
        $this->hold(self::ALICE, Catalog::P1_C, Language::French, Catalog::SET, 1);
        $this->pricing->addPrice(Catalog::P1_C, $this->price('2026-12-19', 100));
        $this->pricing->addPrice(Catalog::P2_C, $this->price('2026-12-25', 100));

        self::assertSame('2026-12-19', $this->value(self::ALICE)->priceDate);
    }

    public function test_without_any_price_the_date_is_null_and_everything_is_unpriced(): void
    {
        $this->hold(self::ALICE, Catalog::P1_C, Language::French, Catalog::SET, 2);

        $view = $this->value(self::ALICE);

        self::assertEquals(new CollectionValueView(null, 0, 0, 2, [new SetValueView(Catalog::SET, 0, 0, 2)]), $view);
    }

    public function test_another_user_does_not_see_the_holdings_and_no_holding_asks_nothing(): void
    {
        $this->hold(self::BOB, Catalog::P1_C, Language::French, Catalog::SET, 9);
        $this->pricing->addPrice(Catalog::P1_C, $this->price('2026-12-19', 100));

        $view = $this->value(self::ALICE);

        self::assertEquals(new CollectionValueView(null, 0, 0, 0, []), $view);
        self::assertSame([], $this->pricing->asked);
    }

    public function test_the_printings_are_priced_with_a_single_query(): void
    {
        $this->hold(self::ALICE, Catalog::P1_C, Language::French, Catalog::SET, 1);
        $this->hold(self::ALICE, Catalog::P2_C, Language::French, Catalog::SET, 1);

        $this->value(self::ALICE);

        self::assertEquals([new GetLatestPrices([Catalog::P1_C, Catalog::P2_C])], $this->pricing->asked);
    }

    private function value(string $userId): CollectionValueView
    {
        return (new GetCollectionValueHandler($this->holdings, $this->pricing))(new GetCollectionValue($userId));
    }

    private function price(string $date, ?int $reference): PriceView
    {
        return new PriceView($date, null, null, $reference, null, null, null, $reference);
    }

    private function hold(string $userId, string $printingId, Language $language, string $setId, int $quantity): void
    {
        $holding = Holding::open($userId, $printingId, $language, Catalog::CARD_1, $setId, new \DateTimeImmutable());
        if ($quantity > 0) {
            $holding->apply($quantity, new \DateTimeImmutable());
        }
        $this->holdings->save($holding);
    }
}

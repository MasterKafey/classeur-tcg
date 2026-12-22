<?php

declare(strict_types=1);

namespace App\Tests\Unit\Collection\Application\Query;

use App\Catalog\Application\Query\GetPrintingDisplays;
use App\Catalog\Application\Query\PrintingDisplayView;
use App\Collection\Application\Query\GetShowcase;
use App\Collection\Application\Query\GetShowcaseHandler;
use App\Collection\Application\Query\ShowcaseCardView;
use App\Collection\Domain\Holding;
use App\Collection\Domain\Language;
use App\Pricing\Application\Query\GetLatestPrices;
use App\Pricing\Application\Query\PriceView;
use App\Shared\Application\QueryBus;
use App\Tests\Collection\InMemory\InMemoryHoldingRepository;
use PHPUnit\Framework\TestCase;

final class GetShowcaseHandlerTest extends TestCase
{
    private const ALICE = '0190a000-0000-7000-8000-000000000001';
    private const BOB = '0190a000-0000-7000-8000-000000000002';
    private const SET = '0190b000-0000-7000-8000-000000000001';

    private InMemoryHoldingRepository $holdings;

    /** @var array<string, PrintingDisplayView> */
    private array $displays = [];

    /** @var array<string, PriceView> */
    private array $prices = [];

    /** @var list<object> */
    private array $asked = [];

    protected function setUp(): void
    {
        $this->holdings = new InMemoryHoldingRepository();
    }

    public function test_ranks_priced_before_unpriced_then_price_desc(): void
    {
        $this->printing('p1', 'c1', '001', 'GMR', 90, 'a.jpg', 100, 1);
        $this->printing('p2', 'c2', '002', 'C', 10, 'b.jpg', 500, 1);
        $this->printing('p3', 'c3', '003', 'GMR', 90, 'c.jpg', null, 1);
        $this->printing('p4', 'c4', '004', 'C', 10, 'd.jpg', 300, 1);

        $views = $this->showcase(self::ALICE);

        self::assertSame(['p2', 'p4', 'p1'], $this->ids($views));
        self::assertSame([500, 300, 100], array_map(static fn (ShowcaseCardView $view): ?int => $view->priceCents, $views));
    }

    public function test_one_entry_per_card_using_its_best_printing(): void
    {
        $this->printing('p1', 'c1', '001', 'C', 10, 'a.jpg', 100, 1);
        $this->printing('p2', 'c1', '001', 'UR', 40, 'b.jpg', 900, 1);
        $this->printing('p3', 'c1', '001', 'SR', 30, 'c.jpg', 400, 1);

        self::assertSame(['p2'], $this->ids($this->showcase(self::ALICE)));
    }

    public function test_unpriced_fall_back_to_rarity_then_number(): void
    {
        $this->printing('p1', 'c1', '010', 'UR', 40, 'a.jpg', null, 1);
        $this->printing('p2', 'c2', '002', 'C', 10, 'b.jpg', null, 1);
        $this->printing('p3', 'c3', '002', 'GMR', 90, 'c.jpg', null, 1);
        $this->printing('p4', 'c4', '010', 'C', 10, 'd.jpg', null, 1);
        $this->printing('p5', 'c5', '002', 'UR', 40, 'e.jpg', null, 1);

        self::assertSame(['p3', 'p5', 'p1'], $this->ids($this->showcase(self::ALICE)));
    }

    public function test_numbers_are_compared_as_text(): void
    {
        $this->printing('p1', 'c1', '9', 'C', 10, 'a.jpg', null, 1);
        $this->printing('p2', 'c2', '10', 'C', 10, 'b.jpg', null, 1);

        self::assertSame(['p2', 'p1'], $this->ids($this->showcase(self::ALICE)));
    }

    public function test_ignores_printings_without_image_and_zero_quantity(): void
    {
        $this->printing('p1', 'c1', '001', 'C', 10, null, 900, 1);
        $this->printing('p2', 'c2', '002', 'C', 10, 'b.jpg', 800, 0);
        $this->printing('p3', 'c3', '003', 'C', 10, 'c.jpg', 100, 1);
        // The best printing of the card has no image: the other one stands for the card.
        $this->printing('p4', 'c4', '004', 'UR', 40, null, 700, 1);
        $this->printing('p5', 'c4', '004', 'C', 10, 'e.jpg', 50, 1);

        self::assertSame(['p3', 'p5'], $this->ids($this->showcase(self::ALICE)));
    }

    public function test_at_most_three_and_empty_when_nothing_owned(): void
    {
        self::assertSame([], $this->showcase(self::ALICE));
        self::assertSame([], $this->asked, 'nothing owned asks nothing');

        foreach ([1, 2, 3, 4, 5] as $index) {
            $this->printing('p'.$index, 'c'.$index, '00'.$index, 'C', 10, 'a'.$index.'.jpg', $index * 100, 1);
        }

        self::assertSame([], $this->showcase(self::BOB));
        self::assertSame(['p5', 'p4', 'p3'], $this->ids($this->showcase(self::ALICE)));
    }

    public function test_quantity_summed_across_languages(): void
    {
        $this->printing('p1', 'c1', '001', 'C', 10, 'a.jpg', 100, 1);
        $this->hold(self::ALICE, 'p1', 'c1', Language::English, 0);

        self::assertSame(['p1'], $this->ids($this->showcase(self::ALICE)));
    }

    public function test_the_view_carries_the_display_and_the_price(): void
    {
        $this->printing('p1', 'c1', '001', 'SR', 30, 'yugioh/MAMO/001.jpg', 250, 2);

        self::assertEquals(
            [new ShowcaseCardView('p1', self::SET, 'MAMO', 'Set MAMO', '001', ['en' => 'Card 001'], 'SR', 'yugioh/MAMO/001.jpg', 250)],
            $this->showcase(self::ALICE),
        );
    }

    /**
     * @param list<ShowcaseCardView> $views
     *
     * @return list<string>
     */
    private function ids(array $views): array
    {
        return array_map(static fn (ShowcaseCardView $view): string => $view->printingId, $views);
    }

    /**
     * @return list<ShowcaseCardView>
     */
    private function showcase(string $userId): array
    {
        $bus = new class($this) implements QueryBus {
            public function __construct(private readonly GetShowcaseHandlerTest $test)
            {
            }

            public function ask(object $query): mixed
            {
                return $this->test->answer($query);
            }
        };

        return (new GetShowcaseHandler($this->holdings, $bus))(new GetShowcase($userId));
    }

    /**
     * @internal called by the fake bus
     */
    public function answer(object $query): mixed
    {
        $this->asked[] = $query;
        $found = [];
        if ($query instanceof GetPrintingDisplays) {
            foreach ($query->printingIds as $id) {
                if (isset($this->displays[$id])) {
                    $found[$id] = $this->displays[$id];
                }
            }

            return $found;
        }
        \assert($query instanceof GetLatestPrices);
        foreach ($query->printingIds as $id) {
            if (isset($this->prices[$id])) {
                $found[$id] = $this->prices[$id];
            }
        }

        return $found;
    }

    private function printing(string $id, string $cardId, string $number, string $rarity, int $sortOrder, ?string $imageKey, ?int $price, int $quantity): void
    {
        $this->displays[$id] = new PrintingDisplayView($id, $cardId, self::SET, 'MAMO', 'Set MAMO', 'yugioh', $number, ['en' => 'Card '.$number], $rarity, $sortOrder, $imageKey);
        if (null !== $price) {
            $this->prices[$id] = new PriceView('2026-12-19', null, null, $price, null, null, null, $price);
        }
        $this->hold(self::ALICE, $id, $cardId, Language::French, $quantity);
    }

    private function hold(string $userId, string $printingId, string $cardId, Language $language, int $quantity): void
    {
        $holding = Holding::open($userId, $printingId, $language, $cardId, self::SET, new \DateTimeImmutable());
        if ($quantity > 0) {
            $holding->apply($quantity, new \DateTimeImmutable());
        }
        $this->holdings->save($holding);
    }
}

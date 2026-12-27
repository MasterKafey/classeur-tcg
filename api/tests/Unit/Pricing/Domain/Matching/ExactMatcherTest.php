<?php

declare(strict_types=1);

namespace App\Tests\Unit\Pricing\Domain\Matching;

use App\Pricing\Domain\MappingOrigin;
use App\Pricing\Domain\MarketProduct;
use App\Pricing\Domain\Matching\ExactMatcher;
use App\Pricing\Domain\Matching\MatchResult;
use App\Pricing\Domain\Matching\PrintingToMatch;
use App\Pricing\Domain\Port\MarketProductRepository;
use App\Pricing\Domain\PriceMapping;
use App\Pricing\Domain\PriceVariant;
use App\Pricing\Domain\ProductId;
use App\Tests\Pricing\InMemory\InMemoryMarketProductRepository;
use PHPUnit\Framework\TestCase;

final class ExactMatcherTest extends TestCase
{
    private const GAME = 'magic';

    public function test_normal_and_foil_of_one_card_share_the_product_with_their_own_variant(): void
    {
        $result = $this->match([
            $this->printing('p-n', 'c1', 'normal', 100),
            $this->printing('p-f', 'c1', 'foil', 100),
        ], $this->products(100));

        self::assertSame(['p-f' => [100, PriceVariant::Foil], 'p-n' => [100, PriceVariant::Normal]], $this->pairs($result));
        self::assertSame([], $result->unmatchedCardIds);
        self::assertNull($result->expansionId);
        self::assertNull($result->reason);
        foreach ($result->mappings as $mapping) {
            self::assertSame(MappingOrigin::Exact, $mapping->origin);
        }
    }

    public function test_etched_is_priced_with_the_foil_fields(): void
    {
        $result = $this->match([$this->printing('p-e', 'c1', 'etched', 100)], $this->products(100));

        self::assertSame(['p-e' => [100, PriceVariant::Foil]], $this->pairs($result));
    }

    public function test_magic_foil_sharing_the_normal_product_reads_foil_fields(): void
    {
        $result = $this->match([
            $this->printing('p-n', 'c1', 'normal', 1990001),
            $this->printing('p-f', 'c1', 'foil', 1990001),
        ], $this->products(1990001));

        self::assertSame(['p-f' => [1990001, PriceVariant::Foil], 'p-n' => [1990001, PriceVariant::Normal]], $this->pairs($result));
    }

    public function test_card_without_normal_printing_reads_foil_fields(): void
    {
        $result = $this->match([$this->printing('p-f', 'c1', 'foil', 1990009)], $this->products(1990009));

        self::assertSame(['p-f' => [1990009, PriceVariant::Foil]], $this->pairs($result));
    }

    public function test_etched_sharing_the_product_reads_foil_fields(): void
    {
        $result = $this->match([
            $this->printing('p-n', 'c1', 'normal', 100),
            $this->printing('p-e', 'c1', 'etched', 100),
        ], $this->products(100));

        self::assertSame(['p-e' => [100, PriceVariant::Foil], 'p-n' => [100, PriceVariant::Normal]], $this->pairs($result));
    }

    public function test_printing_with_its_own_product_reads_normal_fields(): void
    {
        $result = $this->match([
            $this->printing('p-n', 'c1', 'normal', 805390),
            $this->printing('p-r', 'c1', 'reverse', 805390),
            $this->printing('p-pb', 'c1', 'pokeball', 806408),
        ], $this->products(805390, 806408));

        self::assertSame([
            'p-n' => [805390, PriceVariant::Normal],
            'p-pb' => [806408, PriceVariant::Normal],
            'p-r' => [805390, PriceVariant::Foil],
        ], $this->pairs($result));
    }

    public function test_holo_only_card_reads_normal_fields(): void
    {
        // A card sold only as holo has its base printing stored as normal: its prices are in the normal fields.
        $result = $this->match([$this->printing('p-n', 'c1', 'normal', 826105)], $this->products(826105));

        self::assertSame(['p-n' => [826105, PriceVariant::Normal]], $this->pairs($result));
    }

    public function test_the_normal_product_of_a_manually_mapped_printing_still_decides_the_fields(): void
    {
        $manual = PriceMapping::manual('p-n', 'set-1', self::GAME, ProductId::fromInt(100), PriceVariant::Normal, new \DateTimeImmutable('2026-12-01'));

        $result = $this->match([
            $this->printing('p-n', 'c1', 'normal', 100),
            $this->printing('p-r', 'c1', 'reverse', 100),
        ], $this->products(100), [$manual]);

        self::assertSame(['p-r' => [100, PriceVariant::Foil]], $this->pairs($result));
    }

    public function test_a_manual_mapping_is_kept_and_its_printing_gets_no_proposal(): void
    {
        $manual = PriceMapping::manual('p-f', 'set-1', self::GAME, ProductId::fromInt(200), PriceVariant::Normal, new \DateTimeImmutable('2026-12-01'));

        $result = $this->match([
            $this->printing('p-n', 'c1', 'normal', 100),
            $this->printing('p-f', 'c1', 'foil', 100),
        ], $this->products(100, 200), [$manual]);

        self::assertSame(['p-n' => [100, PriceVariant::Normal]], $this->pairs($result));
        self::assertSame([], $result->unmatchedCardIds);
    }

    public function test_an_unknown_product_is_unmatched(): void
    {
        $result = $this->match([
            $this->printing('p-1', 'c1', 'normal', 999),
            $this->printing('p-2', 'c2', 'normal', 100),
        ], $this->products(100));

        self::assertSame(['p-2' => [100, PriceVariant::Normal]], $this->pairs($result));
        self::assertSame(['c1'], $result->unmatchedCardIds);
    }

    public function test_a_null_id_is_unmatched_once_per_card(): void
    {
        $result = $this->match([
            $this->printing('p-n', 'c1', 'normal', null),
            $this->printing('p-f', 'c1', 'foil', null),
        ], $this->products(100));

        self::assertSame([], $result->mappings);
        self::assertSame(['c1'], $result->unmatchedCardIds);
    }

    /**
     * @param list<PrintingToMatch> $printings
     * @param list<PriceMapping>    $manual
     */
    private function match(array $printings, MarketProductRepository $products, array $manual = []): MatchResult
    {
        return (new ExactMatcher())->match($printings, null, $manual, $products, self::GAME);
    }

    private function printing(string $printingId, string $cardId, string $finish, ?int $cardmarketId): PrintingToMatch
    {
        return new PrintingToMatch($printingId, $cardId, 'Name', 'common', 10, $finish, $cardmarketId);
    }

    /**
     * @return array<string, array{int, PriceVariant}> printing => [product, variant]
     */
    private function pairs(MatchResult $result): array
    {
        $pairs = [];
        foreach ($result->mappings as $mapping) {
            $pairs[$mapping->printingId] = [$mapping->productId->toInt(), $mapping->variant];
        }
        ksort($pairs);

        return $pairs;
    }

    private function products(int ...$ids): MarketProductRepository
    {
        $repository = new InMemoryMarketProductRepository();
        $repository->replaceAll(self::GAME, array_map(
            static fn (int $id): MarketProduct => new MarketProduct(self::GAME, ProductId::fromInt($id), 'Product '.$id, 1),
            $ids,
        ));

        return $repository;
    }
}

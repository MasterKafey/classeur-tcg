<?php

declare(strict_types=1);

namespace App\Tests\Unit\Pricing\Domain;

use App\Pricing\Domain\Exception\InvalidProductId;
use App\Pricing\Domain\MappingOrigin;
use App\Pricing\Domain\PriceMapping;
use App\Pricing\Domain\PriceVariant;
use App\Pricing\Domain\ProductId;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PriceMappingTest extends TestCase
{
    private const PRINTING = '0199aaaa-bbbb-7ccc-8ddd-0000000000a1';
    private const SET = '0199aaaa-bbbb-7ccc-8ddd-000000000001';

    public function test_product_id_keeps_a_positive_integer(): void
    {
        self::assertSame(98, ProductId::fromInt(98)->toInt());
        self::assertTrue(ProductId::fromInt(98)->equals(ProductId::fromInt(98)));
        self::assertFalse(ProductId::fromInt(98)->equals(ProductId::fromInt(120)));
    }

    #[DataProvider('invalidProductIds')]
    public function test_product_id_refuses_zero_and_negatives(int $value): void
    {
        $this->expectException(InvalidProductId::class);

        ProductId::fromInt($value);
    }

    /**
     * @return iterable<string, array{int}>
     */
    public static function invalidProductIds(): iterable
    {
        yield 'zero' => [0];
        yield 'negative' => [-1];
    }

    public function test_manual_mapping_carries_the_manual_origin(): void
    {
        $at = new \DateTimeImmutable('2026-12-20 10:00:00+00:00');

        $mapping = PriceMapping::manual(strtoupper(self::PRINTING), strtoupper(self::SET), 'yugioh', ProductId::fromInt(98), PriceVariant::Normal, $at);

        self::assertSame(MappingOrigin::Manual, $mapping->origin());
        self::assertSame(self::PRINTING, $mapping->printingId());
        self::assertSame(self::SET, $mapping->setId());
        self::assertSame('yugioh', $mapping->game());
        self::assertSame(98, $mapping->productId()->toInt());
        self::assertSame(PriceVariant::Normal, $mapping->variant());
        self::assertSame($at, $mapping->mappedAt());
    }

    public function test_heuristic_mapping_carries_the_heuristic_origin(): void
    {
        $mapping = PriceMapping::heuristic(self::PRINTING, self::SET, 'yugioh', ProductId::fromInt(120), PriceVariant::Normal, new \DateTimeImmutable());

        self::assertSame(MappingOrigin::Heuristic, $mapping->origin());
    }
}

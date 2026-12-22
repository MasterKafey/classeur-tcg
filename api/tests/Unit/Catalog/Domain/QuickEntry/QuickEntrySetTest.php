<?php

declare(strict_types=1);

namespace App\Tests\Unit\Catalog\Domain\QuickEntry;

use App\Catalog\Domain\QuickEntry\QuickEntrySet;
use App\Catalog\Domain\RarityCode;
use PHPUnit\Framework\TestCase;

final class QuickEntrySetTest extends TestCase
{
    private function set(): QuickEntrySet
    {
        /** @var array<string, list<RarityCode>> $numbers */
        $numbers = ['123' => [RarityCode::fromString('C')], 'CLB-662' => [RarityCode::fromString('R')], '7★' => [RarityCode::fromString('M')]];

        return new QuickEntrySet($numbers, []);
    }

    public function test_number_matching_ignores_case_and_returns_the_set_spelling(): void
    {
        $set = $this->set();

        self::assertSame('CLB-662', $set->numberMatching('clb-662'));
        self::assertSame('CLB-662', $set->numberMatching('CLB-662'));
        self::assertSame('123', $set->numberMatching('123'));
        self::assertSame('7★', $set->numberMatching('7★'));
    }

    public function test_number_matching_is_null_for_an_unknown_number(): void
    {
        self::assertNull($this->set()->numberMatching('999'));
        self::assertNull($this->set()->numberMatching(''));
    }
}

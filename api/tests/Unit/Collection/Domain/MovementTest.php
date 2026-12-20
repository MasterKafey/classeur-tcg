<?php

declare(strict_types=1);

namespace App\Tests\Unit\Collection\Domain;

use App\Collection\Domain\BatchId;
use App\Collection\Domain\Language;
use App\Collection\Domain\Movement;
use App\Collection\Domain\MovementId;
use PHPUnit\Framework\TestCase;

final class MovementTest extends TestCase
{
    public function test_identifiers_are_kept_in_lower_case(): void
    {
        $movement = new Movement(
            MovementId::generate(),
            BatchId::generate(),
            '0199AAAA-BBBB-7CCC-8DDD-EEEEFFFF0001',
            '0199AAAA-BBBB-7CCC-8DDD-0000000000A1',
            Language::Italian,
            2,
            2,
            new \DateTimeImmutable('2026-12-20 10:00:00+00:00'),
        );

        self::assertSame('0199aaaa-bbbb-7ccc-8ddd-eeeeffff0001', $movement->userId());
        self::assertSame('0199aaaa-bbbb-7ccc-8ddd-0000000000a1', $movement->printingId());
    }
}

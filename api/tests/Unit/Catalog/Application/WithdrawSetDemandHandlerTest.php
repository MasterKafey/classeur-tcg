<?php

declare(strict_types=1);

namespace App\Tests\Unit\Catalog\Application;

use App\Catalog\Application\Command\WithdrawSetDemand;
use App\Catalog\Application\Command\WithdrawSetDemandHandler;
use App\Catalog\Domain\SetId;
use App\Tests\Catalog\InMemory\InMemorySetDemandRepository;
use PHPUnit\Framework\TestCase;

final class WithdrawSetDemandHandlerTest extends TestCase
{
    private const ALICE = '0190a000-0000-7000-8000-000000000001';
    private const BOB = '0190a000-0000-7000-8000-000000000002';

    public function test_withdraw_removes_only_this_users_demand_and_is_idempotent(): void
    {
        $demands = new InMemorySetDemandRepository();
        $handler = new WithdrawSetDemandHandler($demands);
        $set = SetId::generate();
        $other = SetId::generate();
        $demands->add(self::ALICE, $set);
        $demands->add(self::ALICE, $other);
        $demands->add(self::BOB, $set);

        $handler(new WithdrawSetDemand(self::ALICE, $set->toString()));
        $handler(new WithdrawSetDemand(self::ALICE, $set->toString()));

        self::assertTrue($demands->hasDemand($other));
        $demands->remove(self::BOB, $set);
        self::assertFalse($demands->hasDemand($set));
    }

    public function test_malformed_set_id_is_ignored(): void
    {
        $demands = new InMemorySetDemandRepository();
        $set = SetId::generate();
        $demands->add(self::ALICE, $set);

        (new WithdrawSetDemandHandler($demands))(new WithdrawSetDemand(self::ALICE, 'not-a-uuid'));

        self::assertTrue($demands->hasDemand($set));
    }
}

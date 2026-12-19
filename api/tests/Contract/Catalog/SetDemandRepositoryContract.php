<?php

declare(strict_types=1);

namespace App\Tests\Contract\Catalog;

use App\Catalog\Domain\Port\SetDemandRepository;
use App\Catalog\Domain\SetId;

/**
 * Behaviour every SetDemandRepository implementation must honour (in-memory and Doctrine alike).
 */
trait SetDemandRepositoryContract
{
    private const USER_A = '0199aaaa-bbbb-7ccc-8ddd-eeeeffff0001';
    private const USER_B = '0199aaaa-bbbb-7ccc-8ddd-eeeeffff0002';

    abstract protected function demandRepository(): SetDemandRepository;

    public function test_set_demand_add_is_idempotent_and_remove_all_for_user(): void
    {
        $repository = $this->demandRepository();
        $first = SetId::generate();
        $second = SetId::generate();

        self::assertFalse($repository->hasDemand($first));

        $repository->add(self::USER_A, $first);
        $repository->add(self::USER_A, $first);
        $repository->add(self::USER_B, $first);
        $repository->add(self::USER_A, $second);

        self::assertTrue($repository->hasDemand($first));
        self::assertTrue($repository->hasDemand($second));

        $repository->remove(self::USER_A, $first);
        $repository->remove(self::USER_A, $first);
        self::assertTrue($repository->hasDemand($first), 'another user still wants it');

        $repository->removeAllForUser(self::USER_A);
        self::assertFalse($repository->hasDemand($second));
        self::assertTrue($repository->hasDemand($first));

        $repository->removeAllForUser(self::USER_B);
        $repository->removeAllForUser(self::USER_B);
        self::assertFalse($repository->hasDemand($first));
    }
}

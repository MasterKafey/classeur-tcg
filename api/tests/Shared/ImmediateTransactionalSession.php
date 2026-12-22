<?php

declare(strict_types=1);

namespace App\Tests\Shared;

use App\Shared\Application\TransactionalSession;

final class ImmediateTransactionalSession implements TransactionalSession
{
    /** @var list<string|null> */
    public array $locks = [];

    /** True while the work runs, so that a test can tell what happens inside the transaction. */
    public bool $active = false;

    public function transactional(callable $work, ?string $lock = null): mixed
    {
        $this->locks[] = $lock;
        $this->active = true;
        try {
            return $work();
        } finally {
            $this->active = false;
        }
    }
}

<?php

declare(strict_types=1);

namespace App\Tests\Shared;

use App\Shared\Application\TransactionalSession;

final class ImmediateTransactionalSession implements TransactionalSession
{
    /** @var list<string|null> */
    public array $locks = [];

    public function transactional(callable $work, ?string $lock = null): mixed
    {
        $this->locks[] = $lock;

        return $work();
    }
}

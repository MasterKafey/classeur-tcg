<?php

declare(strict_types=1);

namespace App\Shared\Application;

/**
 * Runs a unit of work atomically, optionally serialized with every other unit that names the same lock.
 * Check-then-act rules (e.g. "keep one active administrator") need both: the check and the write
 * must happen under the lock, in one transaction.
 */
interface TransactionalSession
{
    /**
     * @template T
     *
     * @param callable(): T $work
     * @param string|null   $lock name of the lock to hold until the end of the transaction
     *
     * @return T
     */
    public function transactional(callable $work, ?string $lock = null): mixed;
}

<?php

declare(strict_types=1);

namespace App\Catalog\Domain\Port;

use App\Catalog\Domain\SetId;

/**
 * Who wants a set's content loaded. The user is an opaque UUID string: Catalog does not know Identity.
 */
interface SetDemandRepository
{
    /**
     * Idempotent.
     */
    public function add(string $userId, SetId $setId): void;

    /**
     * Idempotent.
     */
    public function remove(string $userId, SetId $setId): void;

    public function removeAllForUser(string $userId): void;

    public function hasDemand(SetId $setId): bool;
}

<?php

declare(strict_types=1);

namespace App\Catalog\Application\Port;

/**
 * The sets all users together may add on demand per day: a share is claimed only by a set about to be added (a
 * refused, unknown or duplicate one costs nothing).
 */
interface OnDemandAdditionQuota
{
    /**
     * @throws \Throwable when the quota of the day is used up (reported as 429 too_many_requests)
     */
    public function claim(): void;
}

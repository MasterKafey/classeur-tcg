<?php

declare(strict_types=1);

namespace App\Tests\Shared;

use App\Shared\Application\AsyncCommandBus;

final class SpyAsyncCommandBus implements AsyncCommandBus
{
    /** @var list<object> */
    public array $dispatched = [];

    public function dispatchAsync(object $command): void
    {
        $this->dispatched[] = $command;
    }
}

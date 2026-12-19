<?php

declare(strict_types=1);

namespace App\Shared\Application;

/**
 * Queues a command to be handled later by a worker. Nothing is looked up or written by the caller,
 * so the time taken does not depend on what the command will do. Commands must be serializable.
 */
interface AsyncCommandBus
{
    public function dispatchAsync(object $command): void;
}

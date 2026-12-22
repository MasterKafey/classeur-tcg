<?php

declare(strict_types=1);

namespace App\Tests\Collection;

use App\Shared\Application\CommandBus;

final class RecordingCommandBus implements CommandBus
{
    /** @var list<object> */
    public array $dispatched = [];

    public ?\Throwable $failWith = null;

    public function dispatch(object $command): mixed
    {
        if (null !== $this->failWith) {
            throw $this->failWith;
        }
        $this->dispatched[] = $command;

        return null;
    }
}

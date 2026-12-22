<?php

declare(strict_types=1);

namespace App\Tests\Identity\InMemory;

use App\Identity\Domain\Port\TokenGenerator;

final class SequentialTokenGenerator implements TokenGenerator
{
    private int $counter = 0;

    public function generate(): string
    {
        return 'token-'.++$this->counter;
    }
}

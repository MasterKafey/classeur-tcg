<?php

declare(strict_types=1);

namespace App\Tests\Catalog;

use App\Catalog\Domain\Port\RegionalCodeSource;
use App\Catalog\Domain\Port\RegionalSetCodes;

/** Answers what the test set, records what it was asked, or fails with the exception set. */
final class ScriptedRegionalCodeSource implements RegionalCodeSource
{
    /** @var list<array<string, string>> */
    public array $asked = [];

    /**
     * @param array<string, RegionalSetCodes> $found by set code
     */
    public function __construct(
        public array $found = [],
        public ?\Throwable $failure = null,
    ) {
    }

    public function find(array $sets): array
    {
        $this->asked[] = $sets;
        if (null !== $this->failure) {
            throw $this->failure;
        }

        return array_intersect_key($this->found, $sets);
    }
}

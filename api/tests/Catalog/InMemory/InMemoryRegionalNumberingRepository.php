<?php

declare(strict_types=1);

namespace App\Tests\Catalog\InMemory;

use App\Catalog\Domain\Port\RegionalNumberingRepository;
use App\Catalog\Domain\RegionalNumbering;
use App\Catalog\Domain\SetId;

final class InMemoryRegionalNumberingRepository implements RegionalNumberingRepository
{
    /** @var array<string, RegionalNumbering> by set id */
    private array $numberings = [];

    /** Number of save() calls. */
    public int $saves = 0;

    public function of(SetId $set): RegionalNumbering
    {
        return $this->numberings[$set->toString()] ?? RegionalNumbering::none();
    }

    public function save(SetId $set, RegionalNumbering $numbering): void
    {
        ++$this->saves;
        if ($numbering->isEmpty()) {
            unset($this->numberings[$set->toString()]);

            return;
        }
        $this->numberings[$set->toString()] = $numbering;
    }
}

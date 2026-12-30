<?php

declare(strict_types=1);

namespace App\Catalog\Domain\Port;

use App\Catalog\Domain\RegionalNumbering;
use App\Catalog\Domain\SetId;

/** The regional numbering of each set (none until the regional codes are synchronised). */
interface RegionalNumberingRepository
{
    /** Empty when the set has none. */
    public function of(SetId $set): RegionalNumbering;

    /** Replaces the numbering of the set; an empty one removes it. */
    public function save(SetId $set, RegionalNumbering $numbering): void;
}

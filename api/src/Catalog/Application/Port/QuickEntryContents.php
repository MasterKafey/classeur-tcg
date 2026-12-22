<?php

declare(strict_types=1);

namespace App\Catalog\Application\Port;

use App\Catalog\Application\Query\QuickEntryContent;
use App\Catalog\Domain\SetId;

/**
 * The content of a set as quick entry reads it. The preview asks for it at every keystroke: an implementation
 * may keep it for a short time, and the content merge tells it when it changes.
 */
interface QuickEntryContents
{
    public function of(SetId $set): QuickEntryContent;

    /** The content of the set has just changed: the next call reads it again. */
    public function forget(SetId $set): void;
}

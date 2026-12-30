<?php

declare(strict_types=1);

namespace App\Catalog\Application\Command;

/**
 * What SyncRegionalCodes did, returned through the command bus (the console command prints it).
 */
final readonly class SyncRegionalCodesResult
{
    public function __construct(
        /** Sets the source found. */
        public int $found,
        /** Sets having at least one regional code differing from their own, after the run. */
        public int $withCodes,
        /** Sets whose codes or numbering changed. */
        public int $changed,
        /** Sets the source did not find: logged, left as they were. */
        public int $notFound,
        /** Regional cards (all sets) without a counterpart in the set: logged, left unmapped. */
        public int $unmatched = 0,
        /** Ready sets queued again: a French edition to show, but a content merged by the old numbering rules. */
        public int $resynchronised = 0,
    ) {
    }
}

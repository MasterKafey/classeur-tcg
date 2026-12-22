<?php

declare(strict_types=1);

namespace App\LegacyImport\Application;

/**
 * One line of the import report: what became of one set of the old site.
 */
final readonly class SetReport
{
    /** Already loaded in Classeur. */
    public const READY = 'prête';
    /** Loaded by this import. */
    public const LOADED = 'chargée';
    /** Not loaded yet, left as is by a dry run. */
    public const TO_LOAD = 'à charger';
    /** Still not loaded after the attempt (the source failed). */
    public const NOT_LOADED = 'non chargée';
    /** Unknown to Classeur, even after refreshing the list of sets. */
    public const MISSING = 'absente du catalogue';

    public function __construct(
        public string $code,
        public string $state,
        /** copies of the old site */
        public int $legacyCopies,
        /** copies brought by the user's import batches into the printings of this set (dry run: once imported) */
        public int $importedCopies,
        public int $unmatchedLines,
        /** French names recorded as validated (dry run: that would be) */
        public int $namesValidated,
        /** French names already right */
        public int $namesAlreadyGood,
        /** prices recorded (dry run: prices matched to a printing) */
        public int $pricesInserted,
    ) {
    }

    /**
     * As many copies imported as the old site holds for this set.
     */
    public function isComplete(): bool
    {
        return $this->legacyCopies === $this->importedCopies;
    }
}

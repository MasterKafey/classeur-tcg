<?php

declare(strict_types=1);

namespace App\LegacyImport\Application;

/**
 * What the import of the old site did (or would do, for a dry run), set by set.
 */
final readonly class ImportReport
{
    /**
     * @param list<SetReport>     $sets       in the order of the old site
     * @param list<UnmatchedLine> $unmatched
     * @param list<string>        $linkedSets codes of the sets linked to their Cardmarket expansion (dry run: that would be)
     */
    public function __construct(
        public bool $dryRun,
        public string $legacyUser,
        public array $sets,
        public array $unmatched,
        /** holding lines added to the collection by this run */
        public int $linesImported,
        /** holding lines skipped because a previous run already imported them */
        public int $linesAlreadyImported,
        public array $linkedSets,
    ) {
    }

    public function legacyCopies(): int
    {
        return array_sum(array_map(static fn (SetReport $set): int => $set->legacyCopies, $this->sets));
    }

    public function importedCopies(): int
    {
        return array_sum(array_map(static fn (SetReport $set): int => $set->importedCopies, $this->sets));
    }

    public function unmatchedCopies(): int
    {
        return array_sum(array_map(static fn (UnmatchedLine $line): int => $line->quantity, $this->unmatched));
    }

    /**
     * Every holding of the old site found its printing, and every set has as many copies imported as the old site.
     */
    public function isComplete(): bool
    {
        return [] === $this->unmatched && [] === $this->incompleteSets();
    }

    /**
     * @return list<SetReport> the sets whose imported copies differ from those of the old site
     */
    public function incompleteSets(): array
    {
        return array_values(array_filter($this->sets, static fn (SetReport $set): bool => !$set->isComplete()));
    }
}

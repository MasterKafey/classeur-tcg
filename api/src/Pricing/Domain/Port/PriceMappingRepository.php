<?php

declare(strict_types=1);

namespace App\Pricing\Domain\Port;

use App\Pricing\Domain\PriceMapping;

interface PriceMappingRepository
{
    /**
     * @return list<PriceMapping> every mapping of the set, whatever its origin
     */
    public function ofSet(string $setId): array;

    /**
     * @param list<string> $setIds
     *
     * @return list<PriceMapping>
     */
    public function ofSets(array $setIds): array;

    public function ofPrinting(string $printingId): ?PriceMapping;

    /**
     * The printings, among these, that currently have a mapping (whatever its origin): only they are priced.
     *
     * @param list<string> $printingIds
     *
     * @return list<string> lower-case identifiers, each once; unmapped or malformed identifiers are absent
     */
    public function mappedAmong(array $printingIds): array;

    /**
     * Replaces the computed (heuristic and exact) mappings of the set with these ones. Manual mappings are never
     * touched, and a computed mapping never replaces one of them.
     *
     * @param list<PriceMapping> $mappings
     */
    public function replaceComputed(string $setId, array $mappings): void;

    /**
     * Creates or replaces the mapping of the printing (whatever its previous origin) with this manual one.
     */
    public function saveManual(PriceMapping $mapping): void;

    /**
     * Removes the printing's mapping if it is manual. Idempotent.
     */
    public function removeManual(string $printingId): void;
}

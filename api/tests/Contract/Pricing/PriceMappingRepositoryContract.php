<?php

declare(strict_types=1);

namespace App\Tests\Contract\Pricing;

use App\Pricing\Domain\MappingOrigin;
use App\Pricing\Domain\Port\PriceMappingRepository;
use App\Pricing\Domain\PriceMapping;
use App\Pricing\Domain\PriceVariant;
use App\Pricing\Domain\ProductId;

/**
 * Behaviour every PriceMappingRepository implementation must honour (in-memory and DBAL alike).
 */
trait PriceMappingRepositoryContract
{
    private const SET_1 = '0199aaaa-bbbb-7ccc-8ddd-000000000001';
    private const SET_2 = '0199aaaa-bbbb-7ccc-8ddd-000000000002';
    private const PRINTING_1 = '0199aaaa-bbbb-7ccc-8ddd-100000000001';
    private const PRINTING_2 = '0199aaaa-bbbb-7ccc-8ddd-100000000002';
    private const PRINTING_3 = '0199aaaa-bbbb-7ccc-8ddd-100000000003';
    private const PRINTING_4 = '0199aaaa-bbbb-7ccc-8ddd-100000000004';

    abstract protected function mappings(): PriceMappingRepository;

    public function test_replace_computed_replaces_heuristics_and_keeps_manual_ones(): void
    {
        $repository = $this->mappings();
        $repository->replaceComputed(self::SET_1, [
            $this->heuristic(self::PRINTING_1, self::SET_1, 11),
            $this->heuristic(self::PRINTING_2, self::SET_1, 12),
        ]);
        $repository->saveManual($this->manual(self::PRINTING_3, self::SET_1, 13));
        $repository->replaceComputed(self::SET_2, [$this->heuristic(self::PRINTING_4, self::SET_2, 14)]);

        $repository->replaceComputed(self::SET_1, [$this->heuristic(self::PRINTING_1, self::SET_1, 21)]);

        $byPrinting = $this->byPrinting($repository->ofSet(self::SET_1));
        self::assertSame([self::PRINTING_1, self::PRINTING_3], array_keys($byPrinting));
        self::assertSame(21, $byPrinting[self::PRINTING_1]->productId()->toInt());
        self::assertSame(MappingOrigin::Heuristic, $byPrinting[self::PRINTING_1]->origin());
        self::assertSame(MappingOrigin::Manual, $byPrinting[self::PRINTING_3]->origin());
        self::assertSame(13, $byPrinting[self::PRINTING_3]->productId()->toInt());
        self::assertNotNull($repository->ofPrinting(self::PRINTING_4), 'another set is untouched');
        self::assertNull($repository->ofPrinting(self::PRINTING_2));
    }

    public function test_replace_computed_never_overrides_a_manual_mapping(): void
    {
        $repository = $this->mappings();
        $repository->saveManual($this->manual(self::PRINTING_1, self::SET_1, 13));

        $repository->replaceComputed(self::SET_1, [$this->heuristic(self::PRINTING_1, self::SET_1, 99)]);

        $mapping = $repository->ofPrinting(self::PRINTING_1);
        self::assertNotNull($mapping);
        self::assertSame(MappingOrigin::Manual, $mapping->origin());
        self::assertSame(13, $mapping->productId()->toInt());
    }

    public function test_a_changed_exact_proposal_replaces_the_old_exact_row(): void
    {
        $repository = $this->mappings();
        $repository->replaceComputed(self::SET_1, [$this->exact(self::PRINTING_1, self::SET_1, 5, PriceVariant::Normal)]);

        $repository->replaceComputed(self::SET_1, [$this->exact(self::PRINTING_1, self::SET_1, 6, PriceVariant::Foil)]);

        $mapping = $repository->ofPrinting(self::PRINTING_1);
        self::assertNotNull($mapping);
        self::assertSame(MappingOrigin::Exact, $mapping->origin());
        self::assertSame(6, $mapping->productId()->toInt());
        self::assertSame(PriceVariant::Foil, $mapping->variant());
    }

    public function test_an_exact_row_without_new_proposal_is_removed_and_manual_ones_survive(): void
    {
        $repository = $this->mappings();
        $repository->replaceComputed(self::SET_1, [
            $this->exact(self::PRINTING_1, self::SET_1, 5, PriceVariant::Normal),
            $this->exact(self::PRINTING_2, self::SET_1, 6, PriceVariant::Normal),
        ]);
        $repository->saveManual($this->manual(self::PRINTING_3, self::SET_1, 13));
        $repository->replaceComputed(self::SET_2, [$this->exact(self::PRINTING_4, self::SET_2, 7, PriceVariant::Normal)]);

        $repository->replaceComputed(self::SET_1, [$this->exact(self::PRINTING_1, self::SET_1, 5, PriceVariant::Normal)]);

        self::assertSame([self::PRINTING_1, self::PRINTING_3], array_keys($this->byPrinting($repository->ofSet(self::SET_1))));
        self::assertNull($repository->ofPrinting(self::PRINTING_2));
        self::assertNotNull($repository->ofPrinting(self::PRINTING_4), 'another set is untouched');
    }

    public function test_an_exact_proposal_never_overrides_a_manual_mapping(): void
    {
        $repository = $this->mappings();
        $repository->saveManual($this->manual(self::PRINTING_1, self::SET_1, 13));

        $repository->replaceComputed(self::SET_1, [$this->exact(self::PRINTING_1, self::SET_1, 5, PriceVariant::Normal)]);

        self::assertSame(MappingOrigin::Manual, $repository->ofPrinting(self::PRINTING_1)?->origin());
    }

    public function test_save_manual_replaces_a_heuristic_mapping_of_the_same_printing(): void
    {
        $repository = $this->mappings();
        $repository->replaceComputed(self::SET_1, [$this->heuristic(self::PRINTING_1, self::SET_1, 11)]);

        $repository->saveManual(new PriceMapping(self::PRINTING_1, self::SET_1, 'magic', ProductId::fromInt(77), PriceVariant::Foil, MappingOrigin::Manual, $this->at()));

        $mapping = $repository->ofPrinting(self::PRINTING_1);
        self::assertNotNull($mapping);
        self::assertSame(MappingOrigin::Manual, $mapping->origin());
        self::assertSame(77, $mapping->productId()->toInt());
        self::assertSame(PriceVariant::Foil, $mapping->variant());
        self::assertSame('magic', $mapping->game());
        self::assertSame(self::SET_1, $mapping->setId());
        self::assertSame($this->at()->getTimestamp(), $mapping->mappedAt()->getTimestamp());
        self::assertCount(1, $repository->ofSet(self::SET_1));
    }

    public function test_save_manual_always_stores_the_mapping_as_manual(): void
    {
        $repository = $this->mappings();

        $repository->saveManual($this->heuristic(self::PRINTING_1, self::SET_1, 11));

        self::assertSame(MappingOrigin::Manual, $repository->ofPrinting(self::PRINTING_1)?->origin());
        self::assertSame(MappingOrigin::Manual, $repository->ofSet(self::SET_1)[0]->origin());
    }

    public function test_remove_manual_removes_only_a_manual_mapping_and_is_idempotent(): void
    {
        $repository = $this->mappings();
        $repository->saveManual($this->manual(self::PRINTING_1, self::SET_1, 13));
        $repository->replaceComputed(self::SET_1, [$this->heuristic(self::PRINTING_2, self::SET_1, 12)]);

        $repository->removeManual(self::PRINTING_1);
        $repository->removeManual(self::PRINTING_1);
        $repository->removeManual(self::PRINTING_2);

        self::assertNull($repository->ofPrinting(self::PRINTING_1));
        self::assertNotNull($repository->ofPrinting(self::PRINTING_2));
    }

    public function test_of_sets_gathers_the_mappings_of_several_sets(): void
    {
        $repository = $this->mappings();
        $repository->replaceComputed(self::SET_1, [$this->heuristic(self::PRINTING_1, self::SET_1, 11)]);
        $repository->replaceComputed(self::SET_2, [$this->heuristic(self::PRINTING_2, self::SET_2, 12)]);

        self::assertSame([], $repository->ofSets([]));
        self::assertCount(2, $repository->ofSets([self::SET_1, self::SET_2]));
        self::assertCount(1, $repository->ofSets([self::SET_2]));
        self::assertNull($repository->ofPrinting(self::PRINTING_3));
    }

    public function test_mapped_among_keeps_only_the_printings_having_a_mapping(): void
    {
        $repository = $this->mappings();
        $repository->replaceComputed(self::SET_1, [$this->heuristic(self::PRINTING_1, self::SET_1, 11)]);
        $repository->saveManual($this->manual(self::PRINTING_2, self::SET_2, 12));
        $repository->saveManual($this->manual(self::PRINTING_3, self::SET_1, 13));
        $repository->removeManual(self::PRINTING_3);

        $mapped = $repository->mappedAmong([strtoupper(self::PRINTING_1), self::PRINTING_2, self::PRINTING_3, self::PRINTING_4, 'not-a-uuid']);

        self::assertEqualsCanonicalizing([self::PRINTING_1, self::PRINTING_2], $mapped);
        self::assertSame([], $repository->mappedAmong([]));
    }

    private function exact(string $printingId, string $setId, int $productId, PriceVariant $variant): PriceMapping
    {
        return new PriceMapping($printingId, $setId, 'magic', ProductId::fromInt($productId), $variant, MappingOrigin::Exact, $this->at());
    }

    /**
     * @param list<PriceMapping> $mappings
     *
     * @return array<string, PriceMapping>
     */
    private function byPrinting(array $mappings): array
    {
        $byPrinting = [];
        foreach ($mappings as $mapping) {
            $byPrinting[$mapping->printingId()] = $mapping;
        }
        ksort($byPrinting);

        return $byPrinting;
    }

    private function at(): \DateTimeImmutable
    {
        return new \DateTimeImmutable('2026-12-20 06:00:00+00:00');
    }

    private function heuristic(string $printingId, string $setId, int $productId): PriceMapping
    {
        return PriceMapping::heuristic($printingId, $setId, 'yugioh', ProductId::fromInt($productId), PriceVariant::Normal, $this->at());
    }

    private function manual(string $printingId, string $setId, int $productId): PriceMapping
    {
        return PriceMapping::manual($printingId, $setId, 'yugioh', ProductId::fromInt($productId), PriceVariant::Normal, $this->at());
    }
}

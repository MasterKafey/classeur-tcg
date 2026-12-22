<?php

declare(strict_types=1);

namespace App\Tests\Unit\Catalog\Infrastructure;

use App\Catalog\Application\Port\QuickEntryContents;
use App\Catalog\Application\Query\QuickEntryContent;
use App\Catalog\Domain\SetId;
use App\Catalog\Infrastructure\Cache\CachedQuickEntryContents;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Clock\MockClock;

final class CachedQuickEntryContentsTest extends TestCase
{
    private MockClock $clock;
    private CountingQuickEntryContents $inner;
    private CachedQuickEntryContents $cached;

    protected function setUp(): void
    {
        $this->clock = new MockClock('2026-12-21 10:00:00');
        $this->inner = new CountingQuickEntryContents();
        $this->cached = new CachedQuickEntryContents($this->inner, new ArrayAdapter(clock: $this->clock));
    }

    public function test_the_second_call_does_not_read_the_inner_source_again(): void
    {
        $set = SetId::generate();

        $first = $this->cached->of($set);
        $second = $this->cached->of($set);

        self::assertSame(1, $this->inner->reads);
        self::assertEquals($first, $second);
        self::assertSame(['001' => ['cardId' => 'card-1', 'names' => ['en' => 'Card']]], $second->cards);
    }

    public function test_each_set_has_its_own_entry(): void
    {
        $this->cached->of(SetId::generate());
        $this->cached->of(SetId::generate());

        self::assertSame(2, $this->inner->reads);
    }

    public function test_the_content_is_kept_for_one_minute(): void
    {
        $set = SetId::generate();
        $this->cached->of($set);

        $this->clock->sleep(CachedQuickEntryContents::LIFETIME_SECONDS - 1);
        $this->cached->of($set);
        self::assertSame(1, $this->inner->reads);

        $this->clock->sleep(2);
        $this->cached->of($set);
        self::assertSame(2, $this->inner->reads);
    }

    public function test_forgetting_a_set_reads_it_again_and_tells_the_inner_source(): void
    {
        $set = SetId::generate();
        $other = SetId::generate();
        $this->cached->of($set);
        $this->cached->of($other);

        $this->cached->forget($set);
        $this->cached->of($set);
        $this->cached->of($other);

        self::assertSame(3, $this->inner->reads);
        self::assertSame([$set->toString()], $this->inner->forgotten);
    }
}

final class CountingQuickEntryContents implements QuickEntryContents
{
    public int $reads = 0;
    /** @var list<string> */
    public array $forgotten = [];

    #[\Override]
    public function of(SetId $set): QuickEntryContent
    {
        ++$this->reads;

        return new QuickEntryContent(['001' => ['cardId' => 'card-1', 'names' => ['en' => 'Card']]], ['001' => ['C' => ['normal' => 'printing-1']]]);
    }

    #[\Override]
    public function forget(SetId $set): void
    {
        $this->forgotten[] = $set->toString();
    }
}

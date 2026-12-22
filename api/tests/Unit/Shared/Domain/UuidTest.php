<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Domain;

use App\Shared\Domain\Uuid;
use App\Tests\Shared\FrozenClock;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class SampleId extends Uuid
{
}

final class OtherId extends Uuid
{
}

final class UuidTest extends TestCase
{
    private const FORMAT = '/^[0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/';

    protected function tearDown(): void
    {
        Uuid::useClock(null);
    }

    public function test_generated_ids_are_version_7_and_strictly_increasing_within_one_millisecond(): void
    {
        Uuid::useClock(new FrozenClock('2026-01-01 10:00:00.123'));

        $ids = [];
        for ($i = 0; $i < 2000; ++$i) {
            $ids[] = SampleId::generate()->toString();
        }

        foreach ($ids as $id) {
            self::assertMatchesRegularExpression(self::FORMAT, $id);
        }
        $sorted = $ids;
        sort($sorted, \SORT_STRING);
        self::assertSame($sorted, $ids);
        self::assertCount(2000, array_unique($ids));
    }

    public function test_generated_id_embeds_the_millisecond_of_the_clock(): void
    {
        $at = new \DateTimeImmutable('2026-03-04 05:06:07.089');
        Uuid::useClock(new FrozenClock($at->format('Y-m-d H:i:s.v')));

        $timestamp = (int) hexdec(str_replace('-', '', substr(SampleId::generate()->toString(), 0, 13)));

        self::assertSame((int) $at->format('Uv'), $timestamp);
    }

    public function test_ids_keep_increasing_when_the_clock_goes_backwards_or_the_counter_is_exhausted(): void
    {
        $clock = new FrozenClock('2026-01-01 10:00:00.500');
        Uuid::useClock($clock);
        $previous = SampleId::generate()->toString();

        $clock->advance('-1 second');
        for ($i = 0; $i < 10000; ++$i) {
            $id = SampleId::generate()->toString();
            self::assertGreaterThan($previous, $id);
            $previous = $id;
        }
    }

    public function test_a_later_millisecond_gives_a_later_id(): void
    {
        $clock = new FrozenClock('2026-01-01 10:00:00.000');
        Uuid::useClock($clock);
        $first = SampleId::generate()->toString();

        $clock->advance('+1 second');

        self::assertGreaterThan($first, SampleId::generate()->toString());
    }

    public function test_from_string_accepts_a_valid_uuid_and_normalizes_case(): void
    {
        $id = SampleId::fromString('018F3C2A-1B2C-7D3E-8F4A-5B6C7D8E9F00');

        self::assertSame('018f3c2a-1b2c-7d3e-8f4a-5b6c7d8e9f00', $id->toString());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function garbage(): iterable
    {
        yield 'word' => ['nope'];
        yield 'empty' => [''];
        yield 'too short' => ['018f3c2a-1b2c-7d3e-8f4a-5b6c7d8e9f0'];
        yield 'too long' => ['018f3c2a-1b2c-7d3e-8f4a-5b6c7d8e9f000'];
        yield 'non hex' => ['018f3c2a-1b2c-7d3e-8f4a-5b6c7d8e9fzz'];
        yield 'trailing newline' => ["018f3c2a-1b2c-7d3e-8f4a-5b6c7d8e9f00\n"];
        yield 'leading junk' => ['x018f3c2a-1b2c-7d3e-8f4a-5b6c7d8e9f00'];
    }

    #[DataProvider('garbage')]
    public function test_from_string_rejects_garbage(string $value): void
    {
        $this->expectException(\InvalidArgumentException::class);

        SampleId::fromString($value);
    }

    #[DataProvider('garbage')]
    public function test_is_valid_rejects_garbage(string $value): void
    {
        self::assertFalse(SampleId::isValid($value));
    }

    public function test_is_valid_accepts_any_case(): void
    {
        self::assertTrue(SampleId::isValid('018F3C2A-1B2C-7D3E-8F4A-5B6C7D8E9F00'));
        self::assertTrue(SampleId::isValid('018f3c2a-1b2c-7d3e-8f4a-5b6c7d8e9f00'));
    }

    public function test_equality_compares_value(): void
    {
        $a = SampleId::fromString('018f3c2a-1b2c-7d3e-8f4a-5b6c7d8e9f00');

        self::assertTrue($a->equals(SampleId::fromString('018F3C2A-1B2C-7D3E-8F4A-5B6C7D8E9F00')));
        self::assertFalse($a->equals(SampleId::fromString('018f3c2a-1b2c-7d3e-8f4a-5b6c7d8e9f01')));
    }

    public function test_equality_requires_same_class(): void
    {
        $a = SampleId::fromString('018f3c2a-1b2c-7d3e-8f4a-5b6c7d8e9f00');
        $b = OtherId::fromString('018f3c2a-1b2c-7d3e-8f4a-5b6c7d8e9f00');

        self::assertFalse($a->equals($b));
    }

    public function test_it_is_stringable_so_that_the_orm_can_use_it_as_an_identifier(): void
    {
        $id = SampleId::fromString('018f3c2a-1b2c-7d3e-8f4a-5b6c7d8e9f00');

        self::assertSame('018f3c2a-1b2c-7d3e-8f4a-5b6c7d8e9f00', (string) $id);
    }

    public function test_frozen_clock_advances(): void
    {
        $clock = new FrozenClock('2026-01-01 10:00:00');

        self::assertSame('2026-01-01 10:00:00', $clock->now()->format('Y-m-d H:i:s'));
        $clock->advance('+2 hours');
        self::assertSame('2026-01-01 12:00:00', $clock->now()->format('Y-m-d H:i:s'));
    }
}

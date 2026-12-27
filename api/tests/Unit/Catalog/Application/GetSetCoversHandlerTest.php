<?php

declare(strict_types=1);

namespace App\Tests\Unit\Catalog\Application;

use App\Catalog\Application\Port\SetCoverReader;
use App\Catalog\Application\Query\GetSetCovers;
use App\Catalog\Application\Query\GetSetCoversHandler;
use PHPUnit\Framework\TestCase;

final class GetSetCoversHandlerTest extends TestCase
{
    private const SET = '0190a000-0000-7000-8000-0000000000a1';
    private const PRINTING = '0190a000-0000-7000-8000-0000000000b1';

    public function test_malformed_and_duplicate_ids_are_filtered_out_before_the_reader(): void
    {
        $reader = new class implements SetCoverReader {
            /** @var list<array{list<string>, list<string>}> */
            public array $calls = [];

            public function covers(array $setIds, array $ownedPrintingIds): array
            {
                $this->calls[] = [$setIds, $ownedPrintingIds];

                return [];
            }
        };

        (new GetSetCoversHandler($reader))(new GetSetCovers(
            ['garbage', self::SET, self::SET, '', "{x}'; DROP TABLE"],
            ['nope', self::PRINTING, self::PRINTING, '{a,b}'],
        ));

        self::assertSame([[[self::SET], [self::PRINTING]]], $reader->calls);
    }

    public function test_no_valid_set_id_does_not_reach_the_reader(): void
    {
        $reader = new class implements SetCoverReader {
            public int $calls = 0;

            public function covers(array $setIds, array $ownedPrintingIds): array
            {
                ++$this->calls;

                return [];
            }
        };

        self::assertSame([], (new GetSetCoversHandler($reader))(new GetSetCovers(['garbage'], [self::PRINTING])));
        self::assertSame(0, $reader->calls);
    }
}

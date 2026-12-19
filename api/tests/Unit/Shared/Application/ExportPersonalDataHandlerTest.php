<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Application;

use App\Shared\Application\PersonalData\ExportPersonalData;
use App\Shared\Application\PersonalData\ExportPersonalDataHandler;
use App\Shared\Application\PersonalData\PersonalDataContributor;
use PHPUnit\Framework\TestCase;

final class ExportPersonalDataHandlerTest extends TestCase
{
    private function contributor(string $key): PersonalDataContributor
    {
        return new class($key) implements PersonalDataContributor {
            public function __construct(private readonly string $key)
            {
            }

            public function key(): string
            {
                return $this->key;
            }

            public function export(string $userId): array
            {
                return ['owner' => $userId, 'from' => $this->key];
            }
        };
    }

    public function test_it_aggregates_every_contributor_by_key_for_the_requested_user(): void
    {
        $handler = new ExportPersonalDataHandler([$this->contributor('identity'), $this->contributor('collection')]);

        self::assertSame(
            [
                'identity' => ['owner' => 'u1', 'from' => 'identity'],
                'collection' => ['owner' => 'u1', 'from' => 'collection'],
            ],
            $handler(new ExportPersonalData('u1')),
        );
    }

    public function test_it_accepts_a_lazy_iterable(): void
    {
        $generator = (function (): \Generator {
            yield $this->contributor('a');
        })();

        self::assertSame(['a' => ['owner' => 'u1', 'from' => 'a']], (new ExportPersonalDataHandler($generator))(new ExportPersonalData('u1')));
    }
}

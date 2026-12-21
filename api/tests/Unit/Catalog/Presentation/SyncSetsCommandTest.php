<?php

declare(strict_types=1);

namespace App\Tests\Unit\Catalog\Presentation;

use App\Catalog\Application\Command\SyncSetList;
use App\Catalog\Application\Command\SyncSetListResult;
use App\Catalog\Domain\Exception\CatalogSourceUnavailable;
use App\Catalog\Presentation\Console\SyncSetsCommand;
use App\Shared\Application\CommandBus;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;

final class SyncSetsCommandTest extends TestCase
{
    public function test_a_source_failure_is_one_line_and_exit_code_1(): void
    {
        $tester = $this->tester(new CatalogSourceUnavailable(previous: new \RuntimeException("HTTP 503\nfrom the source")));

        self::assertSame(1, $tester->execute(['game' => 'yugioh']));
        self::assertStringContainsString('source indisponible : HTTP 503 from the source', $tester->getDisplay());
        self::assertStringNotContainsString('RuntimeException', $tester->getDisplay());
        self::assertStringNotContainsString('#0', $tester->getDisplay(), 'no stack trace');
    }

    public function test_a_source_failure_without_a_reason_is_still_one_line(): void
    {
        $tester = $this->tester(new CatalogSourceUnavailable());

        self::assertSame(1, $tester->execute(['game' => 'yugioh']));
        self::assertStringContainsString('source indisponible : ', $tester->getDisplay());
        self::assertStringNotContainsString('#0', $tester->getDisplay());
    }

    public function test_a_synchronised_list_exits_0(): void
    {
        $tester = $this->tester(new SyncSetListResult(created: 2, updated: 1, unchanged: 0, skipped: 3));

        self::assertSame(0, $tester->execute(['game' => 'yugioh']));
        self::assertStringContainsString('2 créées, 1 mises à jour, 3 ignorées', $tester->getDisplay());
    }

    private function tester(SyncSetListResult|\Throwable $outcome): CommandTester
    {
        $bus = new class($outcome) implements CommandBus {
            public function __construct(private readonly SyncSetListResult|\Throwable $outcome)
            {
            }

            public function dispatch(object $command): mixed
            {
                \assert($command instanceof SyncSetList);
                if ($this->outcome instanceof \Throwable) {
                    throw $this->outcome;
                }

                return $this->outcome;
            }
        };
        $application = new Application();
        $application->addCommand(new SyncSetsCommand($bus));

        return new CommandTester($application->find('app:catalog:sync-sets'));
    }
}

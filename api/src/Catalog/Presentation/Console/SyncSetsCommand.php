<?php

declare(strict_types=1);

namespace App\Catalog\Presentation\Console;

use App\Catalog\Application\Command\SyncSetList;
use App\Catalog\Application\Command\SyncSetListResult;
use App\Catalog\Domain\Exception\CatalogSourceUnavailable;
use App\Catalog\Domain\Exception\GameNotFound;
use App\Shared\Application\CommandBus;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'app:catalog:sync-sets', description: "Synchronise la liste des extensions d'un jeu (immédiat)")]
final readonly class SyncSetsCommand
{
    public function __construct(private CommandBus $bus)
    {
    }

    public function __invoke(SymfonyStyle $io, #[Argument('Code du jeu, ex. yugioh')] string $game): int
    {
        try {
            $result = $this->bus->dispatch(new SyncSetList($game));
        } catch (GameNotFound|\InvalidArgumentException) {
            $io->error(\sprintf('Jeu inconnu : %s', $game));

            return Command::FAILURE;
        } catch (CatalogSourceUnavailable $e) {
            $reason = trim((string) preg_replace('/\s+/', ' ', '' !== $e->getMessage() ? $e->getMessage() : ($e->getPrevious()?->getMessage() ?? '')));
            $io->getErrorStyle()->writeln(\sprintf('<error>source indisponible : %s</error>', OutputFormatter::escape($reason)));

            return Command::FAILURE;
        }
        \assert($result instanceof SyncSetListResult);

        $io->writeln(\sprintf('%d créées, %d mises à jour, %d ignorées', $result->created, $result->updated, $result->skipped));

        return Command::SUCCESS;
    }
}

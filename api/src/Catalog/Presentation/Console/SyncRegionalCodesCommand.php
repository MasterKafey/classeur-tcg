<?php

declare(strict_types=1);

namespace App\Catalog\Presentation\Console;

use App\Catalog\Application\Command\SyncRegionalCodes;
use App\Catalog\Application\Command\SyncRegionalCodesResult;
use App\Catalog\Domain\Exception\CatalogSourceUnavailable;
use App\Catalog\Domain\Exception\GameNotFound;
use App\Shared\Application\CommandBus;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'app:catalog:sync-regional-codes', description: "Lit les codes régionaux des extensions d'un jeu (LOB = LDD en français), immédiatement")]
final readonly class SyncRegionalCodesCommand
{
    public function __construct(private CommandBus $bus)
    {
    }

    public function __invoke(SymfonyStyle $io, #[Argument('Code du jeu')] string $game = 'yugioh'): int
    {
        try {
            $result = $this->bus->dispatch(new SyncRegionalCodes($game));
        } catch (GameNotFound|\InvalidArgumentException) {
            $io->error(\sprintf('Jeu inconnu : %s', $game));

            return Command::FAILURE;
        } catch (CatalogSourceUnavailable $e) {
            $reason = trim((string) preg_replace('/\s+/', ' ', '' !== $e->getMessage() ? $e->getMessage() : ($e->getPrevious()?->getMessage() ?? '')));
            $io->getErrorStyle()->writeln(\sprintf('<error>source indisponible : %s</error>', OutputFormatter::escape($reason)));

            return Command::FAILURE;
        }
        \assert($result instanceof SyncRegionalCodesResult);

        $io->writeln(\sprintf(
            '%d trouvées, %d avec un code régional, %d modifiées, %d introuvables, %d %s',
            $result->found,
            $result->withCodes,
            $result->changed,
            $result->notFound,
            $result->unmatched,
            $result->unmatched > 1 ? 'cartes régionales sans correspondance (voir les journaux)' : 'carte régionale sans correspondance',
        ));
        if ($result->resynchronised > 0) {
            $io->writeln(\sprintf('%d extension(s) à édition française remise(s) en synchronisation (contenu de l\'ancienne numérotation).', $result->resynchronised));
        }

        return Command::SUCCESS;
    }
}

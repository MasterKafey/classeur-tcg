<?php

declare(strict_types=1);

namespace App\Catalog\Presentation\Console;

use App\Catalog\Application\Command\ForceSetSync;
use App\Catalog\Domain\GameCode;
use App\Catalog\Domain\Port\SetRepository;
use App\Shared\Application\CommandBus;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'app:catalog:sync-set', description: "Met en file la synchronisation du contenu d'une extension")]
final readonly class SyncSetCommand
{
    public function __construct(
        private SetRepository $sets,
        private CommandBus $bus,
    ) {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Argument('Code du jeu, ex. yugioh')] string $game,
        #[Argument("Code de l'extension, ex. MAMO")] string $code,
    ): int {
        try {
            $set = $this->sets->findByCode(GameCode::fromString($game), mb_strtoupper(trim($code)));
        } catch (\InvalidArgumentException) {
            $set = null;
        }
        if (null === $set) {
            $io->error(\sprintf("Extension inconnue : %s %s (lancer app:catalog:sync-sets d'abord ?)", $game, $code));

            return Command::FAILURE;
        }

        $this->bus->dispatch(new ForceSetSync($set->id()->toString()));
        $io->writeln(\sprintf('Synchronisation de %s mise en file.', $set->code()));

        return Command::SUCCESS;
    }
}

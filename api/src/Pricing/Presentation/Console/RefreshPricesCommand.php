<?php

declare(strict_types=1);

namespace App\Pricing\Presentation\Console;

use App\Pricing\Application\Command\RefreshPrices;
use App\Pricing\Application\Port\PricingModules;
use App\Shared\Application\CommandBus;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:pricing:refresh',
    description: 'Met à jour les cotes Cardmarket d\'un jeu',
    help: <<<'HELP'
        Télécharge les fichiers Cardmarket du jeu (au plus une fois toutes les 20 h, sinon le cache est relu),
        calcule les correspondances et enregistre les cotes du jour.

        La mise à jour s'exécute <comment>immédiatement, dans cette commande</comment> (pas de mise en file) :
        utile pour l'exploitation et les tests de bout en bout. Sans --set, toutes les extensions suivies et
        prêtes du jeu sont traitées.

          <info>php %command.full_name% yugioh</info>
          <info>php %command.full_name% yugioh --set=0197c4e0-5f3a-7b2c-9d1e-8a4b6c2d1e0f</info>
        HELP,
)]
final readonly class RefreshPricesCommand
{
    public function __construct(
        private PricingModules $modules,
        private CommandBus $bus,
    ) {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Argument('Code du jeu, ex. yugioh')] string $game,
        #[Option("Identifiant d'une extension (UUID) : elle seule est traitée")] ?string $set = null,
    ): int {
        if (null === $this->modules->find($game)) {
            $io->error(\sprintf('Pas de cotes pour le jeu « %s ».', $game));

            return Command::FAILURE;
        }

        // Synchronous on purpose: RefreshPrices has no messenger routing, only AsyncCommandBus queues it.
        $this->bus->dispatch(new RefreshPrices($game, null === $set ? null : [$set]));
        $io->success(\sprintf('Cotes de %s mises à jour.', $game));

        return Command::SUCCESS;
    }
}

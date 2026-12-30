<?php

declare(strict_types=1);

namespace App\Catalog\Presentation\Console;

use App\Catalog\Application\Command\AddOnDemandSet;
use App\Catalog\Application\Exception\OnDemandSetExists;
use App\Catalog\Application\Exception\OnDemandSetNotFound;
use App\Catalog\Application\Exception\OnDemandSetRefused;
use App\Catalog\Application\Query\LookUpOnDemandSets;
use App\Catalog\Application\Query\OnDemandSetView;
use App\Shared\Application\CommandBus;
use App\Shared\Application\QueryBus;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * The page's « Ajouter une extension Yugipedia », for operations: lists the sets found, or adds the one of --reference
 * (its cards are loaded by the worker). No rate limit.
 */
#[AsCommand(name: 'app:catalog:add-yugipedia-set', description: 'Cherche une extension sur Yugipedia, ou ajoute celle de --reference')]
final readonly class AddYugipediaSetCommand
{
    public function __construct(
        private QueryBus $queries,
        private CommandBus $commands,
    ) {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Argument('Code du jeu, ex. yugioh')] string $game,
        #[Argument('Code ou page Yugipedia, ex. SK2 (ignoré avec --reference)')] string $query = '',
        #[Option('Référence de la liste à ajouter, telle que listée')] ?string $reference = null,
    ): int {
        if (null === $reference) {
            /** @var list<OnDemandSetView> $views */
            $views = $this->queries->ask(new LookUpOnDemandSets($game, $query));
            if ([] === $views) {
                $io->warning('Aucune extension trouvée.');

                return Command::FAILURE;
            }
            $io->table(['Référence', 'Code', 'Nom', 'Région', 'Cartes', 'Ajout'], array_map(static fn (OnDemandSetView $view): array => [
                $view->reference, $view->code, $view->name, $view->region ?? '', $view->cardCount, $view->addable ? 'oui' : ($view->refusal ?? 'non'),
            ], $views));

            return Command::SUCCESS;
        }

        try {
            /** @var string $setId */
            $setId = $this->commands->dispatch(new AddOnDemandSet($game, $reference));
        } catch (OnDemandSetExists $e) {
            $io->error(\sprintf('Déjà au catalogue (%s).', $e->setId));

            return Command::FAILURE;
        } catch (OnDemandSetRefused $e) {
            $io->error(\sprintf('Refusée : %s.', $e->reason));

            return Command::FAILURE;
        } catch (OnDemandSetNotFound) {
            $io->error('Aucune liste sous cette référence.');

            return Command::FAILURE;
        }
        $io->success(\sprintf('Extension %s ajoutée, chargement des cartes mis en file.', $setId));

        return Command::SUCCESS;
    }
}

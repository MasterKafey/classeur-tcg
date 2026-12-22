<?php

declare(strict_types=1);

namespace App\LegacyImport\Presentation\Console;

use App\LegacyImport\Application\CollectionImportFailed;
use App\LegacyImport\Application\ImportLegacyData;
use App\LegacyImport\Application\ImportRefused;
use App\LegacyImport\Application\ImportReport;
use App\LegacyImport\Application\Port\LegacySourceNotConfigured;
use App\LegacyImport\Application\SetReport;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:legacy:import',
    description: "Reprend les données de l'ancien site (collection, noms français, cotes) dans un compte Classeur",
    help: <<<'HELP'
        Lit l'ancienne base (LEGACY_DATABASE_URL, dans api/.env.local) sans jamais l'écrire, puis :
        charge et suit ses extensions, reprend les possessions en français, enregistre les noms français validés,
        l'historique des cotes, et demande les cotes du jour.
        Relancer la commande n'ajoute rien de neuf.

        Le compte Classeur doit exister (inscription sur le site) et être confirmé.

          <info>php %command.full_name% --user=moi@exemple.fr --dry-run</info>
          <info>php %command.full_name% --user=moi@exemple.fr</info>

        Codes de sortie :
          0  tout est repris ;
          1  deux cas : refus avant toute écriture (compte inconnu ou pas confirmé, compte de l'ancienne base absent,
             LEGACY_DATABASE_URL vide), rien n'est écrit ; ou « La reprise de la collection a échoué » : aucune possession
             n'est ajoutée, mais les extensions suivies et chargées, les noms et les cotes déjà repris restent
             (relancer la commande est sans risque) ;
          2  des lignes ne sont pas rapprochées ou des exemplaires manquent.
        HELP,
)]
final readonly class ImportLegacyCommand
{
    public const UNMATCHED = 2;

    public function __construct(private ImportLegacyData $import)
    {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Option('Adresse e-mail du compte Classeur')] string $user = '',
        #[Option("Identifiant du compte dans l'ancienne base (obligatoire s'il y en a plusieurs)")] ?string $legacyUser = null,
        #[Option('Tout lire et rapprocher sans rien écrire')] bool $dryRun = false,
    ): int {
        if ('' === trim($user)) {
            $io->error('Indique le compte Classeur : --user=<adresse e-mail>.');

            return Command::FAILURE;
        }

        try {
            $report = ($this->import)($user, $legacyUser, $dryRun);
        } catch (ImportRefused|LegacySourceNotConfigured $refused) {
            $io->error($refused->getMessage());

            return Command::FAILURE;
        } catch (CollectionImportFailed $failed) {
            $io->error('La reprise de la collection a échoué : '.$failed->getMessage());

            return Command::FAILURE;
        }

        $this->render($io, $report);

        return $report->isComplete() ? Command::SUCCESS : self::UNMATCHED;
    }

    private function render(SymfonyStyle $io, ImportReport $report): void
    {
        $io->title(\sprintf("Reprise de l'ancien compte « %s »", $report->legacyUser));
        if ($report->dryRun) {
            $io->note("Simulation (--dry-run) : rien n'est écrit dans Classeur. Les nombres sont ceux qui seraient repris ; une extension « à charger » n'est pas rapprochée.");
        }

        $io->table(
            ['Extension', 'État', 'Exemplaires (ancien / repris)', 'Non rapprochées', 'Noms validés', 'Noms déjà bons', $report->dryRun ? 'Cotes rapprochées' : 'Cotes insérées'],
            array_map(static fn (SetReport $set): array => [
                $set->code,
                $set->state,
                \sprintf('%d / %d', $set->legacyCopies, $set->importedCopies),
                $set->unmatchedLines,
                $set->namesValidated,
                $set->namesAlreadyGood,
                $set->pricesInserted,
            ], $report->sets),
        );

        $io->text(\sprintf('Lignes de possession : %d reprises, %d déjà reprises.', $report->linesImported, $report->linesAlreadyImported));

        foreach ($report->incompleteSets() as $set) {
            $io->warning(\sprintf("%s : %d exemplaires dans l'ancien site, %d repris.", $set->code, $set->legacyCopies, $set->importedCopies));
        }

        if ([] !== $report->unmatched) {
            $io->section('Lignes non rapprochées');
            $io->listing(array_map(strval(...), $report->unmatched));
        }

        $total = \sprintf(
            'Total : %d exemplaires dans l\'ancienne base, %d repris, %d non rapprochés.',
            $report->legacyCopies(),
            $report->importedCopies(),
            $report->unmatchedCopies(),
        );
        if ($report->isComplete()) {
            $io->success([$total, \sprintf('Tous les exemplaires sont repris (%d).', $report->legacyCopies())]);
        } else {
            $io->warning([$total, [] === $report->unmatched
                ? "Des extensions n'ont pas autant d'exemplaires repris que dans l'ancien site : elles sont signalées ci-dessus."
                : 'Des lignes ne sont pas rapprochées : elles sont listées ci-dessus.']);
        }
    }
}

<?php

declare(strict_types=1);

namespace App\Identity\Presentation\Console;

use App\Identity\Application\Command\PurgeReport;
use App\Identity\Application\Command\PurgeStaleAccounts;
use App\Shared\Application\CommandBus;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Run every day at 04:00 Paris by the worker (IdentitySchedule); available by hand too.
 */
#[AsCommand(name: 'app:identity:purge', description: 'Removes the tokens expired for more than 24 hours, the accounts left unconfirmed for more than 7 days and the expired rate-limiter states')]
final class PurgeCommand extends Command
{
    public function __construct(private readonly CommandBus $commands)
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $report = $this->commands->dispatch(new PurgeStaleAccounts());
        \assert($report instanceof PurgeReport);

        $output->writeln(\sprintf(
            'Removed %d expired token(s) and %d unconfirmed account(s).',
            $report->expiredTokens,
            $report->unconfirmedAccounts,
        ));

        return Command::SUCCESS;
    }
}

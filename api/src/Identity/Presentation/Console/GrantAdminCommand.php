<?php

declare(strict_types=1);

namespace App\Identity\Presentation\Console;

use App\Identity\Application\Command\SetAdminRole;
use App\Identity\Domain\Email;
use App\Identity\Domain\Exception\AccountNotActive;
use App\Identity\Domain\Exception\InvalidEmail;
use App\Identity\Domain\Port\UserRepository;
use App\Shared\Application\CommandBus;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * The first administrator is promoted from the command line: there is no "first account is admin" rule online.
 */
#[AsCommand(name: 'app:user:grant-admin', description: 'Grants the administrator role to an active account')]
final class GrantAdminCommand extends Command
{
    public function __construct(
        private readonly UserRepository $users,
        private readonly CommandBus $commands,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument('email', InputArgument::REQUIRED, 'E-mail address of the account to promote');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $address = $input->getArgument('email');
        \assert(\is_string($address));

        try {
            $email = Email::fromString($address);
        } catch (InvalidEmail) {
            $output->writeln(\sprintf('<error>"%s" is not a valid e-mail address.</error>', $address));

            return Command::FAILURE;
        }

        $user = $this->users->findByEmail($email);
        if (null === $user) {
            $output->writeln(\sprintf('<error>No account with the e-mail address %s.</error>', $email->toString()));

            return Command::FAILURE;
        }

        try {
            // The rule lives in the domain (User::grantAdmin), shared with the HTTP administration.
            $this->commands->dispatch(new SetAdminRole($user->id()->toString(), true));
        } catch (AccountNotActive) {
            $output->writeln(\sprintf('<error>The account %s is not active (status: %s): only a confirmed, unblocked account can be promoted.</error>', $email->toString(), $user->status()->value));

            return Command::FAILURE;
        }

        $output->writeln(\sprintf('%s is now an administrator.', $email->toString()));

        return Command::SUCCESS;
    }
}

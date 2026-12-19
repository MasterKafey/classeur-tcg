<?php

declare(strict_types=1);

namespace App\Identity\Infrastructure\Mailer;

use App\Identity\Domain\Port\IdentityMailer;
use App\Identity\Domain\User;
use Psr\Log\LoggerInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mailer\Exception\ExceptionInterface as MailerException;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Messenger\Exception\ExceptionInterface as MessengerException;
use Symfony\Component\Mime\Address;

/**
 * Identity e-mails. With the Messenger transport configured they are queued (SendEmailMessage is
 * routed to "async"), so SMTP outages do not affect requests. A failure to hand an e-mail over is
 * logged and never propagated: the user can always ask for a new e-mail.
 */
final readonly class SymfonyIdentityMailer implements IdentityMailer
{
    public function __construct(
        private MailerInterface $mailer,
        private LoggerInterface $logger,
        #[Autowire(env: 'APP_WEB_URL')]
        private string $webUrl,
        #[Autowire(env: 'MAILER_FROM')]
        private string $from,
    ) {
    }

    public function sendEmailConfirmation(User $user, string $token): void
    {
        $this->send($user, 'Confirme ton adresse e-mail', 'identity/email/confirmation.html.twig', [
            'confirmationUrl' => $this->link('/confirmer-email', $token),
        ]);
    }

    public function sendAlreadyRegistered(User $user): void
    {
        $this->send($user, 'Tu as déjà un compte Classeur', 'identity/email/already_registered.html.twig', [
            'resetUrl' => $this->webUrl.'/reinitialiser-mot-de-passe',
        ]);
    }

    public function sendPasswordReset(User $user, string $token): void
    {
        $this->send($user, 'Réinitialise ton mot de passe', 'identity/email/password_reset.html.twig', [
            'resetUrl' => $this->link('/reinitialiser-mot-de-passe', $token),
        ]);
    }

    private function link(string $path, string $token): string
    {
        return $this->webUrl.$path.'?token='.rawurlencode($token);
    }

    /**
     * @param array<string, mixed> $context
     */
    private function send(User $user, string $subject, string $template, array $context): void
    {
        $email = (new TemplatedEmail())
            ->from(Address::create($this->from))
            ->to(new Address($user->email()->toString(), $user->displayName()->toString()))
            ->subject($subject)
            ->htmlTemplate($template)
            ->context($context + ['displayName' => $user->displayName()->toString()]);

        try {
            $this->mailer->send($email);
        } catch (MailerException|MessengerException $exception) {
            $this->logger->error('Identity e-mail could not be sent.', ['template' => $template, 'exception' => $exception]);
        }
    }
}

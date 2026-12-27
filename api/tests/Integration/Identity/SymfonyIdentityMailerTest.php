<?php

declare(strict_types=1);

namespace App\Tests\Integration\Identity;

use App\Identity\Domain\CardLanguage;
use App\Identity\Domain\DisplayName;
use App\Identity\Domain\Email;
use App\Identity\Domain\HashedPassword;
use App\Identity\Domain\Port\IdentityMailer;
use App\Identity\Domain\User;
use App\Identity\Domain\UserId;
use App\Identity\Infrastructure\Mailer\SymfonyIdentityMailer;
use App\Tests\Identity\UserFactory;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Bundle\FrameworkBundle\Test\MailerAssertionsTrait;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email as MimeEmail;
use Symfony\Component\Mime\Part\DataPart;
use Symfony\Component\Mime\RawMessage;

final class SymfonyIdentityMailerTest extends KernelTestCase
{
    use MailerAssertionsTrait;

    private function user(): User
    {
        return User::register(
            UserId::generate(),
            Email::fromString('jean@exemple.fr'),
            DisplayName::fromString('Jean <b>Dupont</b>'),
            UserFactory::uniqueHandle(),
            HashedPassword::fromString('hash'),
            CardLanguage::French,
            new \DateTimeImmutable('2026-01-01 10:00:00+00:00'),
        );
    }

    private function mailer(): IdentityMailer
    {
        return self::getContainer()->get(IdentityMailer::class);
    }

    private function lastEmail(): MimeEmail
    {
        $message = self::getMailerMessage();
        self::assertInstanceOf(MimeEmail::class, $message);

        return $message;
    }

    public function test_confirmation_email_goes_to_the_user_with_the_confirmation_link(): void
    {
        $this->mailer()->sendEmailConfirmation($this->user(), 'tok_en-123');

        self::assertQueuedEmailCount(1);
        $email = $this->lastEmail();
        self::assertEmailAddressContains($email, 'To', 'jean@exemple.fr');
        self::assertEmailAddressContains($email, 'From', 'no-reply@classeur.local');
        self::assertEmailHeaderSame($email, 'Subject', 'Confirme ton adresse e-mail');
        self::assertEmailHtmlBodyContains($email, 'http://localhost:5173/confirmer-email?token=tok_en-123');
        self::assertEmailTextBodyContains($email, 'http://localhost:5173/confirmer-email?token=tok_en-123');
    }

    public function test_emails_carry_the_brand_logo_inline(): void
    {
        $this->mailer()->sendPasswordReset($this->user(), 'reset-tok');

        $email = $this->lastEmail();
        $logos = array_values(array_filter(
            $email->getAttachments(),
            static fn (DataPart $part): bool => 'logo.png' === $part->getFilename(),
        ));
        self::assertCount(1, $logos);
        self::assertSame('image/png', $logos[0]->getContentType());
        self::assertStringContainsString('disposition: inline', $logos[0]->asDebugString());
        self::assertEmailHtmlBodyContains($email, 'cid:');
        self::assertEmailHtmlBodyContains($email, 'Classeur');
    }

    public function test_display_name_is_escaped_in_the_html_body(): void
    {
        $this->mailer()->sendEmailConfirmation($this->user(), 'tok');

        $html = $this->lastEmail()->getHtmlBody();
        self::assertIsString($html);
        self::assertStringNotContainsString('<b>Dupont</b>', $html);
        self::assertStringContainsString('&lt;b&gt;Dupont&lt;/b&gt;', $html);
    }

    public function test_already_registered_email_tells_the_user_they_have_an_account(): void
    {
        $this->mailer()->sendAlreadyRegistered($this->user());

        self::assertQueuedEmailCount(1);
        $email = $this->lastEmail();
        self::assertEmailAddressContains($email, 'To', 'jean@exemple.fr');
        self::assertEmailHeaderSame($email, 'Subject', 'Tu as déjà un compte Classeur');
        self::assertEmailHtmlBodyContains($email, 'http://localhost:5173/mot-de-passe-oublie');
        self::assertEmailHtmlBodyNotContains($email, '/reinitialiser-mot-de-passe');
    }

    public function test_password_reset_email_contains_the_reset_link(): void
    {
        $this->mailer()->sendPasswordReset($this->user(), 'reset-tok');

        self::assertQueuedEmailCount(1);
        $email = $this->lastEmail();
        self::assertEmailAddressContains($email, 'To', 'jean@exemple.fr');
        self::assertEmailHeaderSame($email, 'Subject', 'Réinitialise ton mot de passe');
        self::assertEmailHtmlBodyContains($email, 'http://localhost:5173/reinitialiser-mot-de-passe?token=reset-tok');
    }

    public function test_a_transport_failure_never_propagates(): void
    {
        $failing = new class implements MailerInterface {
            public function send(RawMessage $message, ?Envelope $envelope = null): void
            {
                throw new TransportException('SMTP down');
            }
        };
        $mailer = new SymfonyIdentityMailer(
            $failing,
            new NullLogger(),
            'http://localhost:5173',
            'Classeur <no-reply@classeur.local>',
        );

        $mailer->sendEmailConfirmation($this->user(), 'tok');
        $mailer->sendAlreadyRegistered($this->user());
        $mailer->sendPasswordReset($this->user(), 'tok');

        $this->expectNotToPerformAssertions();
    }
}

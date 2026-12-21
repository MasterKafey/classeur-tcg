<?php

declare(strict_types=1);

namespace App\Tests\Unit\Identity\Application;

use App\Identity\Application\Command\ConfirmEmail;
use App\Identity\Application\Command\ConfirmEmailHandler;
use App\Identity\Application\Command\RegisterUser;
use App\Identity\Application\Command\RegisterUserHandler;
use App\Identity\Application\Command\ResendConfirmation;
use App\Identity\Application\Command\ResendConfirmationHandler;
use App\Identity\Domain\Email;
use App\Identity\Domain\Exception\InvalidToken;
use App\Identity\Domain\TokenPurpose;
use App\Identity\Domain\VerificationToken;
use App\Identity\Domain\VerificationTokenId;
use App\Tests\Identity\InMemory\FakePasswordHasher;
use App\Tests\Identity\InMemory\InMemoryUserRepository;
use App\Tests\Identity\InMemory\InMemoryVerificationTokenRepository;
use App\Tests\Identity\InMemory\SequentialTokenGenerator;
use App\Tests\Identity\InMemory\SpyIdentityMailer;
use App\Tests\Shared\FrozenClock;
use App\Tests\Shared\ImmediateTransactionalSession;
use App\Tests\Shared\SpyEventPublisher;
use PHPUnit\Framework\TestCase;

final class ResendConfirmationHandlerTest extends TestCase
{
    private InMemoryUserRepository $users;
    private InMemoryVerificationTokenRepository $tokens;
    private SpyIdentityMailer $mailer;
    private FrozenClock $clock;
    private ResendConfirmationHandler $handler;
    private ConfirmEmailHandler $confirm;

    protected function setUp(): void
    {
        $this->users = new InMemoryUserRepository();
        $this->tokens = new InMemoryVerificationTokenRepository();
        $this->mailer = new SpyIdentityMailer();
        $events = new SpyEventPublisher();
        $this->clock = new FrozenClock();
        $generator = new SequentialTokenGenerator();
        $register = new RegisterUserHandler(
            $this->users,
            $this->tokens,
            new FakePasswordHasher(),
            $generator,
            $this->mailer,
            $events,
            $this->clock,
        );
        $register(new RegisterUser('jean@exemple.fr', 'Jean', 'motdepasse-long'));
        $this->handler = new ResendConfirmationHandler($this->users, $this->tokens, $generator, $this->mailer, $this->clock);
        $this->confirm = new ConfirmEmailHandler($this->users, $this->tokens, $events, $this->clock, new ImmediateTransactionalSession());
    }

    public function test_resend_confirmation_replaces_previous_tokens(): void
    {
        $old = $this->mailer->confirmations[0]['token'];

        ($this->handler)(new ResendConfirmation(' Jean@exemple.fr'));

        self::assertCount(2, $this->mailer->confirmations);
        $new = $this->mailer->confirmations[1]['token'];
        self::assertNotSame($old, $new);
        self::assertSame($this->mailer->confirmations[0]['user'], $this->mailer->confirmations[1]['user']);

        $stored = $this->tokens->all();
        self::assertCount(1, $stored);
        self::assertSame(hash('sha256', $new), $stored[0]->hash());
        self::assertSame(TokenPurpose::EmailConfirmation, $stored[0]->purpose());
        self::assertEquals($this->clock->now()->modify('+48 hours'), $stored[0]->expiresAt());

        try {
            ($this->confirm)(new ConfirmEmail($old));
            self::fail('expected exception');
        } catch (InvalidToken) {
        }

        ($this->confirm)(new ConfirmEmail($new));
    }

    public function test_resend_keeps_password_reset_tokens(): void
    {
        $user = $this->users->findByEmail(Email::fromString('jean@exemple.fr'));
        self::assertNotNull($user);
        $this->tokens->save(VerificationToken::issue(
            VerificationTokenId::generate(),
            $user->id(),
            TokenPurpose::PasswordReset,
            'reset-hash',
            $this->clock->now(),
        ));

        ($this->handler)(new ResendConfirmation('jean@exemple.fr'));

        self::assertNotNull($this->tokens->findByHash('reset-hash'));
    }

    public function test_resend_for_unknown_email_sends_nothing(): void
    {
        ($this->handler)(new ResendConfirmation('inconnu@exemple.fr'));

        self::assertCount(1, $this->mailer->confirmations);
        self::assertCount(1, $this->tokens->all());
    }

    public function test_resend_for_active_email_sends_nothing(): void
    {
        ($this->confirm)(new ConfirmEmail($this->mailer->confirmations[0]['token']));

        ($this->handler)(new ResendConfirmation('jean@exemple.fr'));

        self::assertCount(1, $this->mailer->confirmations);
        self::assertCount(1, $this->tokens->all());
    }
}

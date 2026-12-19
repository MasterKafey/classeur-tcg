<?php

declare(strict_types=1);

namespace App\Tests\Unit\Identity\Application;

use App\Identity\Application\Command\RegisterUser;
use App\Identity\Application\Command\RegisterUserHandler;
use App\Identity\Application\Command\RequestPasswordReset;
use App\Identity\Application\Command\RequestPasswordResetHandler;
use App\Identity\Domain\Email;
use App\Identity\Domain\Exception\InvalidEmail;
use App\Identity\Domain\TokenPurpose;
use App\Identity\Domain\VerificationToken;
use App\Identity\Domain\VerificationTokenId;
use App\Tests\Identity\InMemory\FakePasswordHasher;
use App\Tests\Identity\InMemory\InMemoryUserRepository;
use App\Tests\Identity\InMemory\InMemoryVerificationTokenRepository;
use App\Tests\Identity\InMemory\SequentialTokenGenerator;
use App\Tests\Identity\InMemory\SpyIdentityMailer;
use App\Tests\Shared\FrozenClock;
use App\Tests\Shared\SpyEventPublisher;
use PHPUnit\Framework\TestCase;

final class RequestPasswordResetHandlerTest extends TestCase
{
    private InMemoryUserRepository $users;
    private InMemoryVerificationTokenRepository $tokens;
    private SpyIdentityMailer $mailer;
    private FrozenClock $clock;
    private SequentialTokenGenerator $generator;
    private RequestPasswordResetHandler $handler;

    protected function setUp(): void
    {
        $this->users = new InMemoryUserRepository();
        $this->tokens = new InMemoryVerificationTokenRepository();
        $this->mailer = new SpyIdentityMailer();
        $this->clock = new FrozenClock();
        $this->generator = new SequentialTokenGenerator();
        $register = new RegisterUserHandler(
            $this->users,
            $this->tokens,
            new FakePasswordHasher(),
            $this->generator,
            $this->mailer,
            new SpyEventPublisher(),
            $this->clock,
        );
        $register(new RegisterUser('jean@exemple.fr', 'Jean', 'motdepasse-long'));
        $this->handler = new RequestPasswordResetHandler($this->users, $this->tokens, $this->generator, $this->mailer, $this->clock);
    }

    public function test_a_pending_account_receives_a_reset_token(): void
    {
        ($this->handler)(new RequestPasswordReset(' Jean@exemple.fr'));

        self::assertCount(1, $this->mailer->passwordResets);
        $sent = $this->mailer->passwordResets[0];
        $stored = $this->tokens->findByHash(hash('sha256', $sent['token']));
        self::assertNotNull($stored);
        self::assertSame(TokenPurpose::PasswordReset, $stored->purpose());
        self::assertTrue($stored->userId()->equals($sent['user']->id()));
        self::assertEquals($this->clock->now()->modify('+1 hour'), $stored->expiresAt());
    }

    public function test_an_active_account_receives_a_reset_token(): void
    {
        $user = $this->users->findByEmail(Email::fromString('jean@exemple.fr'));
        self::assertNotNull($user);
        $user->confirmEmail($this->clock->now());

        ($this->handler)(new RequestPasswordReset('jean@exemple.fr'));

        self::assertCount(1, $this->mailer->passwordResets);
    }

    public function test_a_new_request_replaces_previous_reset_tokens_only(): void
    {
        ($this->handler)(new RequestPasswordReset('jean@exemple.fr'));
        $old = $this->mailer->passwordResets[0]['token'];

        ($this->handler)(new RequestPasswordReset('jean@exemple.fr'));

        $new = $this->mailer->passwordResets[1]['token'];
        self::assertNotSame($old, $new);
        self::assertNull($this->tokens->findByHash(hash('sha256', $old)));
        self::assertNotNull($this->tokens->findByHash(hash('sha256', $new)));
        // The e-mail confirmation token issued at registration is untouched.
        self::assertCount(2, $this->tokens->all());
    }

    public function test_an_unknown_email_sends_nothing_and_stores_nothing(): void
    {
        ($this->handler)(new RequestPasswordReset('inconnu@exemple.fr'));

        self::assertSame([], $this->mailer->passwordResets);
        self::assertCount(1, $this->tokens->all());
    }

    public function test_a_blocked_account_sends_nothing_and_stores_nothing(): void
    {
        $user = $this->users->findByEmail(Email::fromString('jean@exemple.fr'));
        self::assertNotNull($user);
        $user->block();

        ($this->handler)(new RequestPasswordReset('jean@exemple.fr'));

        self::assertSame([], $this->mailer->passwordResets);
        self::assertCount(1, $this->tokens->all());
    }

    public function test_the_token_work_is_done_for_known_and_unknown_emails_alike(): void
    {
        // token-1 was used at registration; each request must consume exactly one more.
        ($this->handler)(new RequestPasswordReset('inconnu@exemple.fr'));
        self::assertSame('token-3', $this->generator->generate());

        ($this->handler)(new RequestPasswordReset('jean@exemple.fr'));
        self::assertSame('token-4', $this->mailer->passwordResets[0]['token']);
    }

    public function test_a_previous_reset_token_is_removed_even_when_expired(): void
    {
        $user = $this->users->findByEmail(Email::fromString('jean@exemple.fr'));
        self::assertNotNull($user);
        $this->tokens->save(VerificationToken::issue(VerificationTokenId::generate(), $user->id(), TokenPurpose::PasswordReset, 'old-hash', $this->clock->now()));

        ($this->handler)(new RequestPasswordReset('jean@exemple.fr'));

        self::assertNull($this->tokens->findByHash('old-hash'));
    }

    public function test_a_malformed_email_is_rejected(): void
    {
        $this->expectException(InvalidEmail::class);
        ($this->handler)(new RequestPasswordReset('pas-un-email'));
    }
}

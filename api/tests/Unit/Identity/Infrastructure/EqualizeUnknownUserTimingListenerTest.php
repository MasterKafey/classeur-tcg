<?php

declare(strict_types=1);

namespace App\Tests\Unit\Identity\Infrastructure;

use App\Identity\Infrastructure\Security\EqualizeUnknownUserTimingListener;
use PHPUnit\Framework\TestCase;
use Symfony\Component\PasswordHasher\Hasher\PasswordHasherAwareInterface;
use Symfony\Component\PasswordHasher\Hasher\PasswordHasherFactoryInterface;
use Symfony\Component\PasswordHasher\PasswordHasherInterface;
use Symfony\Component\Security\Core\Exception\UserNotFoundException;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Http\Authenticator\AuthenticatorInterface;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\Credentials\PasswordCredentials;
use Symfony\Component\Security\Http\Authenticator\Passport\Passport;
use Symfony\Component\Security\Http\Event\CheckPassportEvent;

final class EqualizeUnknownUserTimingListenerTest extends TestCase
{
    /**
     * @return array{EqualizeUnknownUserTimingListener, \ArrayObject<int, string>}
     */
    private function listener(): array
    {
        $hashed = new \ArrayObject();
        $hasher = new class($hashed) implements PasswordHasherInterface {
            /** @param \ArrayObject<int, string> $hashed */
            public function __construct(private \ArrayObject $hashed)
            {
            }

            public function hash(#[\SensitiveParameter] string $plainPassword): string
            {
                $this->hashed[] = $plainPassword;

                return 'hash';
            }

            public function verify(string $hashedPassword, #[\SensitiveParameter] string $plainPassword): bool
            {
                return false;
            }

            public function needsRehash(string $hashedPassword): bool
            {
                return false;
            }
        };
        $factory = new class($hasher) implements PasswordHasherFactoryInterface {
            public function __construct(private PasswordHasherInterface $hasher)
            {
            }

            public function getPasswordHasher(string|PasswordAuthenticatedUserInterface|PasswordHasherAwareInterface $user): PasswordHasherInterface
            {
                return $this->hasher;
            }
        };

        return [new EqualizeUnknownUserTimingListener($factory), $hashed];
    }

    private function event(string $identifier): CheckPassportEvent
    {
        $passport = new Passport(
            new UserBadge($identifier, static function (): never {
                throw new UserNotFoundException();
            }),
            new PasswordCredentials('presented-password'),
        );

        return new CheckPassportEvent($this->createStub(AuthenticatorInterface::class), $passport);
    }

    public function test_an_unknown_email_still_costs_a_password_hash_then_stays_unknown(): void
    {
        [$listener, $hashed] = $this->listener();

        try {
            $listener($this->event('inconnu@exemple.fr'));
            self::fail('The user must stay unknown.');
        } catch (UserNotFoundException) {
        }

        self::assertSame(['presented-password'], $hashed->getArrayCopy());
    }

    public function test_a_malformed_email_costs_a_password_hash_too(): void
    {
        [$listener, $hashed] = $this->listener();

        $this->expectException(UserNotFoundException::class);
        try {
            $listener($this->event('pas-un-email'));
        } finally {
            self::assertCount(1, $hashed);
        }
    }
}

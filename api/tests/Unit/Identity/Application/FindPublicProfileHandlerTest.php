<?php

declare(strict_types=1);

namespace App\Tests\Unit\Identity\Application;

use App\Identity\Application\Query\FindPublicProfile;
use App\Identity\Application\Query\FindPublicProfileHandler;
use App\Identity\Application\Query\PublicProfileView;
use App\Identity\Domain\CardLanguage;
use App\Identity\Domain\DisplayName;
use App\Identity\Domain\Email;
use App\Identity\Domain\Handle;
use App\Identity\Domain\HashedPassword;
use App\Identity\Domain\User;
use App\Identity\Domain\UserId;
use App\Tests\Identity\InMemory\InMemoryUserRepository;
use App\Tests\Identity\UserFactory;
use PHPUnit\Framework\TestCase;

final class FindPublicProfileHandlerTest extends TestCase
{
    private InMemoryUserRepository $users;
    private FindPublicProfileHandler $handler;

    protected function setUp(): void
    {
        $this->users = new InMemoryUserRepository();
        $this->handler = new FindPublicProfileHandler($this->users);
    }

    private function save(User $user): User
    {
        $this->users->save($user);

        return $user;
    }

    public function test_an_active_public_profile_is_found(): void
    {
        $user = UserFactory::active(handle: 'etoily');
        $user->changeCardLanguage(CardLanguage::English);
        $user->makeProfilePublic();
        $this->save($user);

        $view = ($this->handler)(new FindPublicProfile('etoily', null));

        self::assertEquals(new PublicProfileView($user->id()->toString(), 'etoily', 'Jean', 'en'), $view);
    }

    public function test_a_private_profile_is_hidden_from_visitors(): void
    {
        $owner = $this->save(UserFactory::active(handle: 'etoily'));
        $visitor = $this->save(UserFactory::active('paul@exemple.fr'));

        self::assertNull(($this->handler)(new FindPublicProfile('etoily', null)));
        self::assertNull(($this->handler)(new FindPublicProfile('etoily', $visitor->id()->toString())));
        self::assertFalse($owner->isProfilePublic());
    }

    public function test_the_owner_sees_their_private_profile(): void
    {
        $owner = $this->save(UserFactory::active(handle: 'etoily'));

        $view = ($this->handler)(new FindPublicProfile('etoily', $owner->id()->toString()));

        self::assertNotNull($view);
        self::assertSame($owner->id()->toString(), $view->userId);
        self::assertSame('etoily', $view->handle);
    }

    public function test_a_blocked_public_profile_is_hidden(): void
    {
        $user = UserFactory::active(handle: 'etoily');
        $user->makeProfilePublic();
        $user->block();
        $this->save($user);

        self::assertNull(($this->handler)(new FindPublicProfile('etoily', null)));
        self::assertNull(($this->handler)(new FindPublicProfile('etoily', $user->id()->toString())));
    }

    public function test_a_pending_public_profile_is_hidden(): void
    {
        $user = User::register(
            UserId::generate(),
            Email::fromString('attente@exemple.fr'),
            DisplayName::fromString('Attente'),
            Handle::fromString('attente'),
            HashedPassword::fromString('hash'),
            CardLanguage::French,
            new \DateTimeImmutable('2026-01-01 10:00:00+00:00'),
        );
        $user->makeProfilePublic();
        $this->save($user);

        self::assertNull(($this->handler)(new FindPublicProfile('attente', null)));
    }

    public function test_an_unknown_or_invalid_handle_gives_nothing(): void
    {
        $user = UserFactory::active(handle: 'etoily');
        $user->makeProfilePublic();
        $this->save($user);

        self::assertNull(($this->handler)(new FindPublicProfile('inconnu', null)));
        self::assertNull(($this->handler)(new FindPublicProfile('admin', null)));
        self::assertNull(($this->handler)(new FindPublicProfile('', 'not-a-uuid')));
    }

    public function test_the_handle_is_matched_whatever_its_case(): void
    {
        $user = UserFactory::active(handle: 'manuel');
        $user->makeProfilePublic();
        $this->save($user);

        self::assertSame('manuel', ($this->handler)(new FindPublicProfile('Manuel', null))?->handle);
        self::assertSame('manuel', ($this->handler)(new FindPublicProfile('MANUEL', null))?->handle);
    }
}

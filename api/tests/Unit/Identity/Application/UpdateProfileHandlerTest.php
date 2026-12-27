<?php

declare(strict_types=1);

namespace App\Tests\Unit\Identity\Application;

use App\Identity\Application\Command\UpdateProfile;
use App\Identity\Application\Command\UpdateProfileHandler;
use App\Identity\Domain\CardLanguage;
use App\Identity\Domain\Exception\HandleAlreadyUsed;
use App\Identity\Domain\Exception\InvalidCardLanguage;
use App\Identity\Domain\Exception\InvalidDisplayName;
use App\Identity\Domain\Exception\InvalidHandle;
use App\Identity\Domain\User;
use App\Identity\Domain\UserId;
use App\Tests\Identity\InMemory\InMemoryUserRepository;
use App\Tests\Identity\UserFactory;
use PHPUnit\Framework\TestCase;

final class UpdateProfileHandlerTest extends TestCase
{
    private InMemoryUserRepository $users;
    private UpdateProfileHandler $handler;
    private string $userId;

    protected function setUp(): void
    {
        $this->users = new InMemoryUserRepository();
        $user = UserFactory::active();
        $this->users->save($user);
        $this->userId = $user->id()->toString();
        $this->handler = new UpdateProfileHandler($this->users);
    }

    private function user(): User
    {
        return $this->users->get(UserId::fromString($this->userId));
    }

    public function test_both_fields_are_updated(): void
    {
        ($this->handler)(new UpdateProfile($this->userId, '  Jeanne  ', 'en'));

        self::assertSame('Jeanne', $this->user()->displayName()->toString());
        self::assertSame(CardLanguage::English, $this->user()->cardLanguage());
    }

    public function test_an_absent_field_is_left_untouched(): void
    {
        ($this->handler)(new UpdateProfile($this->userId, null, 'de'));
        self::assertSame('Jean', $this->user()->displayName()->toString());
        self::assertSame(CardLanguage::German, $this->user()->cardLanguage());

        ($this->handler)(new UpdateProfile($this->userId, 'Jeanne', null));
        self::assertSame('Jeanne', $this->user()->displayName()->toString());
        self::assertSame(CardLanguage::German, $this->user()->cardLanguage());
    }

    public function test_an_invalid_display_name_changes_nothing(): void
    {
        try {
            ($this->handler)(new UpdateProfile($this->userId, 'J', 'en'));
            self::fail('expected InvalidDisplayName');
        } catch (InvalidDisplayName) {
        }

        self::assertSame(CardLanguage::French, $this->user()->cardLanguage());
    }

    public function test_an_invalid_language_changes_nothing(): void
    {
        try {
            ($this->handler)(new UpdateProfile($this->userId, 'Jeanne', 'xx'));
            self::fail('expected InvalidCardLanguage');
        } catch (InvalidCardLanguage) {
        }

        self::assertSame('Jean', $this->user()->displayName()->toString());
    }

    public function test_handle_and_profile_visibility_are_updated(): void
    {
        ($this->handler)(new UpdateProfile($this->userId, null, null, handle: 'mon-pseudo', profilePublic: true));

        self::assertSame('mon-pseudo', $this->user()->handle()->toString());
        self::assertTrue($this->user()->isProfilePublic());
        self::assertSame('Jean', $this->user()->displayName()->toString());

        ($this->handler)(new UpdateProfile($this->userId, null, null, profilePublic: false));

        self::assertSame('mon-pseudo', $this->user()->handle()->toString());
        self::assertFalse($this->user()->isProfilePublic());
    }

    public function test_an_absent_visibility_is_left_untouched(): void
    {
        ($this->handler)(new UpdateProfile($this->userId, null, null, profilePublic: true));
        ($this->handler)(new UpdateProfile($this->userId, 'Jeanne', null));

        self::assertTrue($this->user()->isProfilePublic());
    }

    public function test_an_invalid_handle_changes_nothing(): void
    {
        try {
            ($this->handler)(new UpdateProfile($this->userId, 'Jeanne', null, handle: 'Admin!', profilePublic: true));
            self::fail('expected InvalidHandle');
        } catch (InvalidHandle) {
        }

        self::assertSame('Jean', $this->user()->displayName()->toString());
        self::assertFalse($this->user()->isProfilePublic());
    }

    public function test_the_handle_of_another_account_is_refused(): void
    {
        $this->users->save(UserFactory::active('paul@exemple.fr', handle: 'paul'));

        $this->expectException(HandleAlreadyUsed::class);

        ($this->handler)(new UpdateProfile($this->userId, null, null, handle: 'paul'));
    }

    public function test_keeping_the_own_handle_is_accepted(): void
    {
        $handle = $this->user()->handle()->toString();

        ($this->handler)(new UpdateProfile($this->userId, null, null, handle: $handle));

        self::assertSame($handle, $this->user()->handle()->toString());
    }
}

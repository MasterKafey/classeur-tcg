<?php

declare(strict_types=1);

namespace App\Tests\Unit\Identity\Application;

use App\Identity\Application\Command\UpdateProfile;
use App\Identity\Application\Command\UpdateProfileHandler;
use App\Identity\Domain\CardLanguage;
use App\Identity\Domain\Exception\InvalidCardLanguage;
use App\Identity\Domain\Exception\InvalidDisplayName;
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
}

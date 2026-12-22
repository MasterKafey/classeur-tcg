<?php

declare(strict_types=1);

namespace App\Tests\Unit\Identity\Infrastructure;

use App\Identity\Infrastructure\Security\SecurityCurrentUser;
use App\Identity\Infrastructure\Security\SecurityUser;
use App\Tests\Identity\UserFactory;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Security\Core\User\InMemoryUser;

final class SecurityCurrentUserTest extends TestCase
{
    public function test_it_gives_the_id_of_the_authenticated_user(): void
    {
        $user = SecurityUser::fromUser(UserFactory::active());
        $security = $this->createStub(Security::class);
        $security->method('getUser')->willReturn($user);

        self::assertSame($user->id(), (new SecurityCurrentUser($security))->id());
    }

    public function test_nobody_authenticated_is_a_logic_error(): void
    {
        $security = $this->createStub(Security::class);
        $security->method('getUser')->willReturn(null);

        $this->expectException(\LogicException::class);

        (new SecurityCurrentUser($security))->id();
    }

    public function test_a_foreign_user_type_is_refused(): void
    {
        $security = $this->createStub(Security::class);
        $security->method('getUser')->willReturn(new InMemoryUser('x', null));

        $this->expectException(\LogicException::class);

        (new SecurityCurrentUser($security))->id();
    }
}

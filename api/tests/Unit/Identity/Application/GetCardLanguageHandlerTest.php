<?php

declare(strict_types=1);

namespace App\Tests\Unit\Identity\Application;

use App\Identity\Application\Query\GetCardLanguage;
use App\Identity\Application\Query\GetCardLanguageHandler;
use App\Identity\Domain\CardLanguage;
use App\Tests\Identity\InMemory\InMemoryUserRepository;
use App\Tests\Identity\UserFactory;
use PHPUnit\Framework\TestCase;

final class GetCardLanguageHandlerTest extends TestCase
{
    public function test_gives_the_card_language_of_the_user_and_null_for_an_unknown_one(): void
    {
        $users = new InMemoryUserRepository();
        $french = UserFactory::active('jean@exemple.fr');
        $english = UserFactory::active('john@exemple.fr');
        $english->changeCardLanguage(CardLanguage::English);
        $users->save($french);
        $users->save($english);
        $handler = new GetCardLanguageHandler($users);

        self::assertSame('fr', $handler(new GetCardLanguage($french->id()->toString())));
        self::assertSame('en', $handler(new GetCardLanguage($english->id()->toString())));
        self::assertNull($handler(new GetCardLanguage('0194f2d0-0000-7000-8000-000000000000')));
        self::assertNull($handler(new GetCardLanguage('not-a-uuid')));
    }
}

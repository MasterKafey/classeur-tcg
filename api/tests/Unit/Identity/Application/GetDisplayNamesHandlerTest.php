<?php

declare(strict_types=1);

namespace App\Tests\Unit\Identity\Application;

use App\Identity\Application\Query\GetDisplayNames;
use App\Identity\Application\Query\GetDisplayNamesHandler;
use App\Tests\Identity\InMemory\InMemoryUserRepository;
use App\Tests\Identity\UserFactory;
use PHPUnit\Framework\TestCase;

final class GetDisplayNamesHandlerTest extends TestCase
{
    public function test_it_maps_ids_to_display_names_and_leaves_unknown_ones_out(): void
    {
        $users = new InMemoryUserRepository();
        $user = UserFactory::active('jean@exemple.fr');
        $users->save($user);
        $handler = new GetDisplayNamesHandler($users);

        $names = $handler(new GetDisplayNames([$user->id()->toString(), '0194f2d0-0000-7000-8000-000000000000', 'not-a-uuid']));

        self::assertSame([$user->id()->toString() => 'Jean'], $names);
        self::assertSame([], $handler(new GetDisplayNames([])));
    }
}

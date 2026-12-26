<?php

declare(strict_types=1);

namespace App\Tests\Integration\Catalog;

use App\Catalog\Infrastructure\Game\Pokemon\TcgdexSource;
use App\Tests\Shared\Http\RecordingResponseFactory;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpClient\Response\MockResponse;

/** The wired HTTP stack of the real TCGdex source (the test env selects the fixture source), never the network. */
final class TcgdexSourceWiringTest extends KernelTestCase
{
    public function test_a_transient_error_is_retried_with_the_project_user_agent(): void
    {
        self::bootKernel();
        $container = static::getContainer();
        $responses = $container->get(RecordingResponseFactory::class);
        $responses->queue(
            new MockResponse('{"title":"error"}', ['http_code' => 503]),
            new MockResponse('{"id":"tcgp","sets":[]}'),
            new MockResponse('[]'),
        );

        $sets = $container->get(TcgdexSource::class)->listSets();

        self::assertSame([], $sets);
        $requests = $responses->requests();
        self::assertSame(
            ['https://api.tcgdex.net/v2/fr/series/tcgp', 'https://api.tcgdex.net/v2/fr/series/tcgp', 'https://api.tcgdex.net/v2/fr/sets'],
            array_column($requests, 'url'),
        );
        foreach ($requests as $request) {
            self::assertContains('User-Agent: Classeur/1.0 (+https://github.com/MasterKafey/classeur-tcg)', $request['headers']);
        }
    }
}

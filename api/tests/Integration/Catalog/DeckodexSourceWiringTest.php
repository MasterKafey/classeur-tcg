<?php

declare(strict_types=1);

namespace App\Tests\Integration\Catalog;

use App\Catalog\Infrastructure\Game\Cyberpunk\DeckodexSource;
use App\Tests\Shared\Http\RecordingResponseFactory;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpClient\Response\MockResponse;

/** The wired HTTP stack of the real Deckodex source (the test env selects the fixture source), never the network. */
final class DeckodexSourceWiringTest extends KernelTestCase
{
    public function test_a_transient_error_is_retried_with_the_project_headers(): void
    {
        self::bootKernel();
        $container = static::getContainer();
        $cache = $container->get('cache.catalog_source');
        $cache->clear();
        $responses = $container->get(RecordingResponseFactory::class);
        $responses->queue(
            new MockResponse('{"title":"error"}', ['http_code' => 503]),
            new MockResponse('{"version":"v1","game":"cyberpunk","count":0,"sets":[]}'),
            new MockResponse('{"version":"v1","game":"cyberpunk","count":0,"cards":[]}'),
        );

        try {
            $sets = $container->get(DeckodexSource::class)->listSets();
        } finally {
            // The empty list must not survive the test.
            $cache->clear();
        }

        self::assertSame([], $sets);
        $requests = $responses->requests();
        self::assertSame(
            ['https://deckodex.com/api/v1/cyberpunk/sets', 'https://deckodex.com/api/v1/cyberpunk/sets', 'https://deckodex.com/api/v1/cyberpunk/cards'],
            array_column($requests, 'url'),
        );
        foreach ($requests as $request) {
            self::assertContains('User-Agent: Classeur/1.0 (+https://github.com/MasterKafey/classeur-tcg)', $request['headers']);
            self::assertContains('Accept: application/json', $request['headers']);
        }
    }
}

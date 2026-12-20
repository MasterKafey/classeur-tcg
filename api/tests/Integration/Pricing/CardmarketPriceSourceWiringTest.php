<?php

declare(strict_types=1);

namespace App\Tests\Integration\Pricing;

use App\Pricing\Application\Port\PriceSource;
use App\Pricing\Infrastructure\Cardmarket\CardmarketPriceSource;
use App\Pricing\Infrastructure\Cardmarket\FixtureCardmarketSource;
use App\Tests\Shared\Http\RecordingResponseFactory;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpClient\Response\MockResponse;

final class CardmarketPriceSourceWiringTest extends KernelTestCase
{
    public function test_requests_send_the_project_user_agent_without_any_email(): void
    {
        self::bootKernel();
        $container = static::getContainer();
        $directory = $container->getParameter('app.pricing_cache_directory');
        self::assertStringNotContainsString('/var/pricing', $directory, 'tests never touch the real cache');
        @unlink($directory.'/price_guide_3.json');
        $responses = $container->get(RecordingResponseFactory::class);
        $responses->queue(new MockResponse('{"createdAt": "2026-12-20T02:43:49+0100", "priceGuides": []}'));

        // The wired HTTP stack of the real source (the test env selects the fixture source).
        $source = $container->get(CardmarketPriceSource::class);
        $source->priceGuide('yugioh', 3);
        @unlink($directory.'/price_guide_3.json');

        $requests = $responses->requests();
        self::assertCount(1, $requests);
        self::assertSame('https://downloads.s3.cardmarket.com/productCatalog/priceGuide/price_guide_3.json', $requests[0]['url']);
        self::assertContains('User-Agent: Classeur/1.0 (+https://github.com/MasterKafey/classeur-tcg)', $requests[0]['headers']);
        foreach ($requests[0]['headers'] as $header) {
            self::assertStringNotContainsString('@', $header, 'never an e-mail address');
        }
    }

    public function test_the_test_environment_selects_the_fixture_source(): void
    {
        self::bootKernel();

        self::assertInstanceOf(FixtureCardmarketSource::class, static::getContainer()->get(PriceSource::class));
    }
}

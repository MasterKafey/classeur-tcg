<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Http;

use App\Shared\Infrastructure\Http\ThrottledHttpClient;
use App\Tests\Shared\FrozenClock;
use App\Tests\Shared\Http\RecordingSleeper;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class ThrottledHttpClientTest extends TestCase
{
    private FrozenClock $clock;

    private RecordingSleeper $sleeper;

    private ThrottledHttpClient $client;

    protected function setUp(): void
    {
        $this->clock = new FrozenClock('2026-01-01 00:00:00');
        $this->sleeper = new RecordingSleeper($this->clock);
        $inner = new MockHttpClient(static fn (): MockResponse => new MockResponse('{}'));
        $this->client = new ThrottledHttpClient($inner, $this->clock, $this->sleeper);
    }

    public function test_throttle_waits_100ms_between_requests_to_same_host(): void
    {
        $this->client->request('GET', 'https://db.ygoprodeck.com/api/v7/cardsets.php');
        $this->client->request('GET', 'https://db.ygoprodeck.com/api/v7/cardinfo.php');
        $this->clock->advance('+30 milliseconds');
        $this->client->request('GET', 'https://db.ygoprodeck.com/api/v7/cardinfo.php?language=fr');

        self::assertSame([100_000, 70_000], $this->sleeper->sleeps);
    }

    public function test_first_request_and_requests_spaced_enough_do_not_wait(): void
    {
        $this->client->request('GET', 'https://db.ygoprodeck.com/api/v7/cardsets.php');
        $this->clock->advance('+100 milliseconds');
        $this->client->request('GET', 'https://db.ygoprodeck.com/api/v7/cardsets.php');
        $this->clock->advance('+2 seconds');
        $this->client->request('GET', 'https://db.ygoprodeck.com/api/v7/cardsets.php');

        self::assertSame([], $this->sleeper->sleeps);
    }

    public function test_each_host_has_its_own_delay(): void
    {
        $this->client->request('GET', 'https://db.ygoprodeck.com/api/v7/cardsets.php');
        $this->client->request('GET', 'https://images.ygoprodeck.com/images/cards/1.jpg');
        $this->client->request('GET', 'https://images.ygoprodeck.com/images/cards/2.jpg');

        self::assertSame([100_000], $this->sleeper->sleeps);
    }

    public function test_a_host_can_have_its_own_longer_interval(): void
    {
        $inner = new MockHttpClient(static fn (): MockResponse => new MockResponse('{}'));
        $client = new ThrottledHttpClient($inner, $this->clock, $this->sleeper, 100_000, ['yugipedia.com' => 1_000_000, 'img.yugipedia.com' => 1_000_000]);

        $client->request('GET', 'https://yugipedia.com/api.php?action=query');
        $this->clock->advance('+300 milliseconds');
        $client->request('GET', 'https://YUGIPEDIA.com/api.php?action=query');
        $client->request('GET', 'https://img.yugipedia.com/thumb/a.png');
        $client->request('GET', 'https://img.yugipedia.com/thumb/b.png');
        $client->request('GET', 'https://db.ygoprodeck.com/api/v7/cardsets.php');
        $client->request('GET', 'https://db.ygoprodeck.com/api/v7/cardsets.php');

        self::assertSame([700_000, 1_000_000, 100_000], $this->sleeper->sleeps);
    }
}

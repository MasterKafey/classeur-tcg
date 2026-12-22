<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Presentation\Http;

use App\Shared\Presentation\Http\ProblemJsonExceptionListener;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\RateLimiter\Exception\RateLimitExceededException;
use Symfony\Component\RateLimiter\RateLimit;

final class ProblemJsonExceptionListenerTest extends TestCase
{
    public function test_retry_after_never_exceeds_the_window_of_the_limiter(): void
    {
        // Like the limiters: the end of a one-hour window opened now, rounded up to the whole second.
        $windowEnd = new \DateTimeImmutable('@'.(int) ceil(microtime(true) + 3600));
        $error = new RateLimitExceededException(new RateLimit(0, $windowEnd, false, 20));

        $retryAfter = (int) $this->respond($error)->headers->get('Retry-After');

        self::assertGreaterThanOrEqual(3599, $retryAfter);
        self::assertLessThanOrEqual(3600, $retryAfter);
    }

    public function test_retry_after_is_at_least_one_second(): void
    {
        $error = new RateLimitExceededException(new RateLimit(0, new \DateTimeImmutable('-5 seconds'), false, 20));

        self::assertSame('1', $this->respond($error)->headers->get('Retry-After'));
    }

    private function respond(\Throwable $error): \Symfony\Component\HttpFoundation\Response
    {
        $kernel = $this->createStub(HttpKernelInterface::class);
        $event = new ExceptionEvent($kernel, Request::create('/api/anything'), HttpKernelInterface::MAIN_REQUEST, $error);
        (new ProblemJsonExceptionListener(new NullLogger(), [], false))($event);

        $response = $event->getResponse();
        self::assertNotNull($response);
        self::assertSame(429, $response->getStatusCode());

        return $response;
    }
}

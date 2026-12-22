<?php

declare(strict_types=1);

namespace App\Tests\Unit\Identity\Presentation\Http\Security;

use App\Identity\Presentation\Http\Security\LoginFailureHandler;
use App\Tests\Shared\FrozenClock;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\RateLimiter\PeekableRequestRateLimiterInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\RateLimiter\RateLimit;
use Symfony\Component\Security\Core\Exception\TooManyLoginAttemptsAuthenticationException;

final class LoginFailureHandlerTest extends TestCase
{
    private const string NOW = '2026-12-22 10:00:00';

    /**
     * @return iterable<string, array{int, string}>
     */
    public static function retryAfters(): iterable
    {
        // Window opened at 10:00:00.3, refused at 10:00:00.9: the limiter announces 10:15:01 (rounded up), 901 s
        // after the truncated "now", while the real wait is 899.4 s.
        yield 'window end rounded up, within the opening second' => [901, '900'];
        yield 'exactly the window' => [900, '900'];
        yield 'later in the window' => [123, '123'];
        // Nothing to tell from the limiter: the minutes carried by the exception (15 here).
        yield 'limiter already reset' => [0, '900'];
    }

    #[DataProvider('retryAfters')]
    public function test_retry_after_never_exceeds_the_window_of_the_limiter(int $secondsFromNow, string $expected): void
    {
        $clock = new FrozenClock(self::NOW);
        $limiter = new class($clock->now()->modify(\sprintf('+%d seconds', $secondsFromNow))) implements PeekableRequestRateLimiterInterface {
            public function __construct(private readonly \DateTimeImmutable $retryAfter)
            {
            }

            public function consume(Request $request): RateLimit
            {
                throw new \LogicException('Not used.');
            }

            public function reset(Request $request): void
            {
            }

            public function peek(Request $request): RateLimit
            {
                return new RateLimit(0, $this->retryAfter, false, 5);
            }
        };
        $handler = new LoginFailureHandler($limiter, $clock, '15 minutes');

        $response = $handler->onAuthenticationFailure(new Request(), new TooManyLoginAttemptsAuthenticationException(15));

        self::assertSame(429, $response->getStatusCode());
        self::assertSame($expected, $response->headers->get('Retry-After'));
    }
}

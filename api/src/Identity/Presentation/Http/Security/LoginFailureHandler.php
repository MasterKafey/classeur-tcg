<?php

declare(strict_types=1);

namespace App\Identity\Presentation\Http\Security;

use App\Identity\Infrastructure\Security\AccountBlockedException;
use App\Identity\Infrastructure\Security\AccountNotConfirmedException;
use App\Shared\Domain\Clock;
use App\Shared\Presentation\Http\Problem;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\RateLimiter\PeekableRequestRateLimiterInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Core\Exception\TooManyLoginAttemptsAuthenticationException;
use Symfony\Component\Security\Http\Authentication\AuthenticationFailureHandlerInterface;

final readonly class LoginFailureHandler implements AuthenticationFailureHandlerInterface
{
    private int $windowSeconds;

    public function __construct(
        // The limiter of login_throttling (security.yaml, firewall "main").
        #[Autowire(service: 'security.login_throttling.main.limiter')]
        private PeekableRequestRateLimiterInterface $loginLimiter,
        private Clock $clock,
        // The interval of that limiter (same parameter as security.yaml).
        #[Autowire('%app.login_throttling_interval%')]
        string $interval,
    ) {
        $now = new \DateTimeImmutable('@0');
        $this->windowSeconds = $now->modify('+'.$interval)->getTimestamp() - $now->getTimestamp();
    }

    public function onAuthenticationFailure(Request $request, AuthenticationException $exception): Response
    {
        return match (true) {
            $exception instanceof AccountNotConfirmedException => Problem::response(403, 'email_not_confirmed', 'The email address is not confirmed yet.'),
            $exception instanceof AccountBlockedException => Problem::response(403, 'account_blocked', 'This account is blocked.'),
            $exception instanceof TooManyLoginAttemptsAuthenticationException => Problem::response(429, 'too_many_requests', 'Too many login attempts.', headers: ['Retry-After' => (string) $this->retryAfter($request, $exception)]),
            default => Problem::response(401, 'invalid_credentials', 'Invalid credentials.'),
        };
    }

    /**
     * Seconds until the next attempt is allowed, read from the limiter without consuming anything (the exception
     * only carries rounded minutes, used when the limiter has nothing to tell).
     *
     * The limiter rounds the end of its window up to the whole second (start of the window + interval, rounded up),
     * and the current time is truncated to the second: within the second that opened the window, the difference is
     * the interval + 1. The real wait never exceeds the interval, so the value is capped there.
     */
    private function retryAfter(Request $request, TooManyLoginAttemptsAuthenticationException $exception): int
    {
        $seconds = $this->loginLimiter->peek($request)->getRetryAfter()->getTimestamp() - $this->clock->now()->getTimestamp();
        if ($seconds <= 0) {
            $minutes = $exception->getMessageData()['%minutes%'] ?? null;
            $seconds = \is_int($minutes) ? $minutes * 60 : 60;
        }

        return max(1, min($this->windowSeconds, $seconds));
    }
}

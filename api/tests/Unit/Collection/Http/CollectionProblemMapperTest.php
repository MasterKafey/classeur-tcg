<?php

declare(strict_types=1);

namespace App\Tests\Unit\Collection\Http;

use App\Collection\Domain\Exception\FollowLimitReached;
use App\Collection\Presentation\Http\CollectionProblemMapper;
use PHPUnit\Framework\TestCase;

final class CollectionProblemMapperTest extends TestCase
{
    public function test_follow_limit_reached_is_a_409(): void
    {
        $response = (new CollectionProblemMapper())->toProblem(new FollowLimitReached());

        self::assertNotNull($response);
        self::assertSame(409, $response->getStatusCode());
        self::assertStringContainsString('"code":"follow_limit_reached"', (string) $response->getContent());
    }

    public function test_other_errors_are_left_alone(): void
    {
        self::assertNull((new CollectionProblemMapper())->toProblem(new \RuntimeException()));
    }
}

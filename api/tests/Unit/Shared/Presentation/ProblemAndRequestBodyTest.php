<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Presentation;

use App\Shared\Presentation\Http\Problem;
use App\Shared\Presentation\Http\RequestBody;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;

final class ProblemAndRequestBodyTest extends TestCase
{
    public function test_problem_extensions_are_added_without_overriding_standard_members(): void
    {
        $response = Problem::response(422, 'quick_entry_invalid', 'Invalid.', extensions: ['rejected' => [['token' => 'x', 'reason' => 'unknown_number']], 'code' => 'other']);

        self::assertSame(
            ['type' => 'urn:classeur:problem:quick_entry_invalid', 'title' => 'Invalid.', 'status' => 422, 'code' => 'quick_entry_invalid', 'rejected' => [['token' => 'x', 'reason' => 'unknown_number']]],
            json_decode((string) $response->getContent(), true),
        );
    }

    public function test_int_reads_only_json_integers(): void
    {
        $body = RequestBody::fromRequest(new Request(content: '{"a": 3, "b": -2, "c": "4", "d": 1.0, "e": null, "f": true}'));

        self::assertSame(3, $body->int('a'));
        self::assertSame(-2, $body->int('b'));
        foreach (['c', 'd', 'e', 'f', 'missing'] as $key) {
            self::assertNull($body->int($key), $key);
        }
    }
}

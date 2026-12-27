<?php

declare(strict_types=1);

namespace App\Tests\Unit\Collection\Http;

use App\Collection\Application\Exception\InvalidDays;
use App\Collection\Application\Exception\PublicProfileNotFound;
use App\Collection\Application\Exception\QuickEntryInvalid;
use App\Collection\Domain\Exception\BatchAlreadyUndone;
use App\Collection\Domain\Exception\BatchNotFound;
use App\Collection\Domain\Exception\BatchNotUndoable;
use App\Collection\Domain\Exception\FollowLimitReached;
use App\Collection\Domain\Exception\InvalidDelta;
use App\Collection\Domain\Exception\InvalidLanguage;
use App\Collection\Domain\Exception\NothingToRemove;
use App\Collection\Domain\Exception\PrintingNotFound;
use App\Collection\Domain\Exception\QuantityLimitReached;
use App\Collection\Presentation\Http\CollectionProblemMapper;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CollectionProblemMapperTest extends TestCase
{
    /**
     * @return iterable<string, array{\Throwable, int, string}>
     */
    public static function problems(): iterable
    {
        yield 'follow limit' => [new FollowLimitReached(), 409, 'follow_limit_reached'];
        yield 'quantity limit' => [new QuantityLimitReached(), 422, 'quantity_limit_reached'];
        yield 'nothing to remove' => [new NothingToRemove(), 409, 'nothing_to_remove'];
        yield 'already undone' => [new BatchAlreadyUndone(), 409, 'batch_already_undone'];
        yield 'not undoable' => [new BatchNotUndoable(), 409, 'batch_not_undoable'];
        yield 'invalid days' => [new InvalidDays(), 422, 'invalid_days'];
        yield 'unknown batch' => [new BatchNotFound(), 404, 'not_found'];
        yield 'unknown printing' => [new PrintingNotFound(), 404, 'not_found'];
        yield 'public profile not visible' => [new PublicProfileNotFound(), 404, 'not_found'];
    }

    #[DataProvider('problems')]
    public function test_collection_errors_have_their_status_and_code(\Throwable $error, int $status, string $code): void
    {
        $body = $this->body($error, $status);

        self::assertSame($code, $body['code']);
        self::assertArrayNotHasKey('rejected', $body);
    }

    public function test_invalid_language_and_delta_are_violations(): void
    {
        self::assertSame([['field' => 'language', 'code' => 'invalid_language']], $this->body(new InvalidLanguage(), 422)['violations']);
        self::assertSame([['field' => 'delta', 'code' => 'invalid_delta']], $this->body(new InvalidDelta(), 422)['violations']);
    }

    public function test_quick_entry_invalid_carries_the_rejected_pieces(): void
    {
        $rejected = [['token' => '999', 'reason' => 'unknown_number'], ['token' => '005 zzz', 'reason' => 'unknown_rarity']];

        $body = $this->body(new QuickEntryInvalid($rejected), 422);

        self::assertSame('quick_entry_invalid', $body['code']);
        self::assertSame($rejected, $body['rejected']);
    }

    public function test_other_errors_are_left_alone(): void
    {
        self::assertNull((new CollectionProblemMapper())->toProblem(new \RuntimeException()));
    }

    /**
     * @return array<string, mixed>
     */
    private function body(\Throwable $error, int $status): array
    {
        $response = (new CollectionProblemMapper())->toProblem($error);

        self::assertNotNull($response);
        self::assertSame($status, $response->getStatusCode());
        self::assertSame('application/problem+json', $response->headers->get('Content-Type'));
        $body = json_decode((string) $response->getContent(), true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($body);
        self::assertSame($status, $body['status']);

        /** @var array<string, mixed> $body */
        return $body;
    }
}

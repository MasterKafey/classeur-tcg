<?php

declare(strict_types=1);

namespace App\Tests\Collection;

use App\Shared\Application\QueryBus;

/**
 * Answers each query with the callback registered for its class, and records what was asked.
 */
final class FakeQueryBus implements QueryBus
{
    /** @var list<object> */
    public array $asked = [];

    /**
     * @param array<class-string, \Closure> $answers each callback receives the query of its class
     */
    public function __construct(private readonly array $answers)
    {
    }

    public function ask(object $query): mixed
    {
        $this->asked[] = $query;
        $answer = $this->answers[$query::class] ?? throw new \LogicException('Unexpected query '.$query::class);

        return $answer($query);
    }

    /**
     * @return list<class-string>
     */
    public function askedClasses(): array
    {
        return array_map(static fn (object $query): string => $query::class, $this->asked);
    }
}

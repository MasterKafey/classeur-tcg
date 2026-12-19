<?php

declare(strict_types=1);

namespace App\Tests\Integration\Shared;

use App\Shared\Infrastructure\Messenger\MessengerAsyncCommandBus;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ServiceLocator;
use Symfony\Component\Messenger\Handler\HandlersLocator;
use Symfony\Component\Messenger\MessageBus;
use Symfony\Component\Messenger\Middleware\HandleMessageMiddleware;
use Symfony\Component\Messenger\Middleware\SendMessageMiddleware;
use Symfony\Component\Messenger\Transport\InMemory\InMemoryTransport;
use Symfony\Component\Messenger\Transport\Sender\SendersLocator;

final class MessengerAsyncCommandBusTest extends TestCase
{
    public function test_the_command_is_queued_on_the_named_transport_and_not_handled(): void
    {
        $queue = new InMemoryTransport();
        $other = new InMemoryTransport();
        $handled = [];
        $messageBus = new MessageBus([
            new SendMessageMiddleware(new SendersLocator([], new ServiceLocator([
                'queue' => static fn (): InMemoryTransport => $queue,
                'other' => static fn (): InMemoryTransport => $other,
            ]))),
            new HandleMessageMiddleware(new HandlersLocator([\stdClass::class => [static function () use (&$handled): void {
                $handled[] = true;
            }]])),
        ]);
        $bus = new MessengerAsyncCommandBus($messageBus, 'queue');
        $command = new \stdClass();

        $bus->dispatchAsync($command);

        self::assertSame([], $handled);
        self::assertCount(1, $queue->getSent());
        self::assertSame($command, $queue->getSent()[0]->getMessage());
        self::assertSame([], $other->getSent());
    }
}

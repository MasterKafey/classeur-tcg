<?php

declare(strict_types=1);

namespace App\Collection\Application;

/**
 * Every write to a user's collection (quick entry, adjustment, undo, deletion) holds this lock: they are applied
 * one after the other, and a replayed client request finds the batch the first one recorded.
 */
final class CollectionLock
{
    public static function of(string $userId): string
    {
        return 'collection.holdings.'.strtolower($userId);
    }
}

<?php

declare(strict_types=1);

namespace App\Catalog\Infrastructure\Cache;

use App\Catalog\Application\Port\QuickEntryContents;
use App\Catalog\Application\Query\QuickEntryContent;
use App\Catalog\Domain\SetId;
use Psr\Cache\CacheItemPoolInterface;

/**
 * Keeps the content of a set for a minute, so that typing in the preview does not read the whole set at every
 * keystroke. The content merge forgets it; the lifetime bounds what a merge on another server could leave stale.
 */
final readonly class CachedQuickEntryContents implements QuickEntryContents
{
    public const LIFETIME_SECONDS = 60;

    public function __construct(
        private QuickEntryContents $inner,
        private CacheItemPoolInterface $cache,
    ) {
    }

    #[\Override]
    public function of(SetId $set): QuickEntryContent
    {
        $item = $this->cache->getItem($this->key($set));
        $cached = $item->get();
        if ($item->isHit() && $cached instanceof QuickEntryContent) {
            return $cached;
        }

        $content = $this->inner->of($set);
        $this->cache->save($item->set($content)->expiresAfter(self::LIFETIME_SECONDS));

        return $content;
    }

    #[\Override]
    public function forget(SetId $set): void
    {
        $this->cache->deleteItem($this->key($set));
        $this->inner->forget($set);
    }

    private function key(SetId $set): string
    {
        return 'quick_entry_content.'.$set->toString();
    }
}

<?php

namespace HashtagCms\Invoice\Numbering\Stores;

use HashtagCms\Invoice\Contracts\SequenceStore;
use HashtagCms\Invoice\Exceptions\InvoiceException;
use Illuminate\Contracts\Cache\Factory;
use Illuminate\Contracts\Cache\LockProvider;
use Illuminate\Contracts\Cache\Repository;

/**
 * Counters in the application cache. Beware: flushing the cache restarts the numbering.
 * Prefer the database store for anything legally required to be gap- and duplicate-free.
 */
final class CacheSequenceStore implements SequenceStore
{
    public function __construct(
        private readonly Factory $cache,
        private readonly ?string $store = null,
        private readonly string $prefix = 'hashtagcms-invoice:seq:',
    ) {
    }

    public function next(string $key, int $start = 1): int
    {
        $repository = $this->repository();
        $name = $this->prefix . $key;

        $increment = function () use ($repository, $name, $start): int {
            $current = (int) $repository->get($name, 0);
            $new = max($start, $current + 1);
            $repository->forever($name, $new);

            return $new;
        };

        $store = $repository->getStore();
        if ($store instanceof LockProvider) {
            $value = $store->lock($name . ':lock', 10)->block(10, $increment);
        } else {
            // Without locks the best we can do is the store's own atomic increment.
            $repository->add($name, max(0, $start - 1));
            $value = $repository->increment($name);
            if ($value === false) {
                throw new InvoiceException("The cache store could not increment '{$name}'.");
            }
            if ($value < $start) {
                $repository->forever($name, $start);
                $value = $start;
            }
        }

        return (int) $value;
    }

    public function current(string $key): int
    {
        return (int) $this->repository()->get($this->prefix . $key, 0);
    }

    public function reset(string $key, int $value = 0): void
    {
        $this->repository()->forever($this->prefix . $key, $value);
    }

    private function repository(): Repository
    {
        return $this->cache->store($this->store);
    }
}

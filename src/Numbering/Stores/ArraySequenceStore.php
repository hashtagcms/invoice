<?php

namespace HashtagCms\Invoice\Numbering\Stores;

use HashtagCms\Invoice\Contracts\SequenceStore;

/** In-memory counters (lost at the end of the request). For tests and previews only. */
final class ArraySequenceStore implements SequenceStore
{
    /** @var array<string, int> */
    private array $counters = [];

    public function next(string $key, int $start = 1): int
    {
        $this->counters[$key] = max($start, ($this->counters[$key] ?? 0) + 1);

        return $this->counters[$key];
    }

    public function current(string $key): int
    {
        return $this->counters[$key] ?? 0;
    }

    public function reset(string $key, int $value = 0): void
    {
        $this->counters[$key] = $value;
    }
}

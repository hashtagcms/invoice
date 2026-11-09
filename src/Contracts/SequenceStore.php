<?php

namespace HashtagCms\Invoice\Contracts;

/**
 * Atomic counters behind invoice numbers. next() MUST never hand out the same value twice,
 * even under concurrent requests.
 */
interface SequenceStore
{
    /**
     * Increment the counter and return the new value. When the counter does not exist
     * yet it is created and `$start` is returned.
     */
    public function next(string $key, int $start = 1): int;

    /** Last value handed out, or 0 when the counter does not exist. */
    public function current(string $key): int;

    /** Force the counter to `$value` (the next call to next() returns $value + 1). */
    public function reset(string $key, int $value = 0): void;
}

<?php

namespace HashtagCms\Invoice\Contracts;

use DateTimeInterface;
use HashtagCms\Invoice\Data\SerialNumber;

interface SerialNumberGenerator
{
    /**
     * Issue the next serial number (consumes the counter).
     *
     * @param array<string, mixed> $settings resolved `serial` settings
     */
    public function next(int $siteId, string $series, DateTimeInterface $date, array $settings): SerialNumber;

    /** The number next() would issue, without consuming it. */
    public function peek(int $siteId, string $series, DateTimeInterface $date, array $settings): SerialNumber;

    /** Build a serial number for a manually chosen sequence value (no counter involved). */
    public function make(string $series, int $sequence, DateTimeInterface $date, array $settings): SerialNumber;

    /** Counter key for a site/series/date. Exposed so the admin can show and reset it. */
    public function key(int $siteId, string $series, DateTimeInterface $date, array $settings): string;
}

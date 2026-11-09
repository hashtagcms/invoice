<?php

namespace HashtagCms\Invoice\Pdf;

final class PdfOptions
{
    /**
     * @param string|array<int, float|int> $paper paper name (a4, letter ...) or [0, 0, width_pt, height_pt]
     * @param array<string, string> $margins CSS lengths: top, right, bottom, left
     * @param array<string, mixed> $driverOptions extra options for the driver
     */
    public function __construct(
        public readonly string|array $paper,
        public readonly string $orientation,
        public readonly array $margins = [],
        public readonly ?string $font = null,
        public readonly array $driverOptions = [],
    ) {
    }
}

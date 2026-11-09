<?php

namespace HashtagCms\Invoice\Events;

use HashtagCms\Invoice\Data\Invoice;

/** Fired after the document was written to a disk. */
final class InvoiceSaved
{
    public function __construct(
        public readonly Invoice $invoice,
        public readonly string $disk,
        public readonly string $path,
    ) {
    }
}

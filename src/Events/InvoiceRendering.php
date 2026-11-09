<?php

namespace HashtagCms\Invoice\Events;

use HashtagCms\Invoice\Data\Invoice;

/** Fired just before the invoice HTML is rendered. */
final class InvoiceRendering
{
    public function __construct(public readonly Invoice $invoice)
    {
    }
}

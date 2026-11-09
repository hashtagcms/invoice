<?php

namespace HashtagCms\Invoice\Events;

use HashtagCms\Invoice\Data\Invoice;
use HashtagCms\Invoice\Pdf\PdfResult;

/** Fired after a final invoice was rendered to a document. */
final class InvoiceGenerated
{
    public function __construct(public readonly Invoice $invoice, public readonly PdfResult $result)
    {
    }
}

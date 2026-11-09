<?php

namespace HashtagCms\Invoice\Contracts;

use HashtagCms\Invoice\Data\InvoiceTotals;
use HashtagCms\Invoice\Data\SerialNumber;

/**
 * The read-only shape templates and PDF drivers work with.
 */
interface InvoiceContract
{
    public function serial(): SerialNumber;

    public function seller(): PartyContract;

    public function buyer(): PartyContract;

    public function totals(): InvoiceTotals;

    public function template(): string;

    /** @return array<string, mixed> */
    public function toArray(): array;
}

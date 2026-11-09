<?php

namespace HashtagCms\Invoice\Contracts;

use HashtagCms\Invoice\Data\Invoice;
use Illuminate\Database\Eloquent\Model;

interface InvoiceRepository
{
    /**
     * Record a finalised invoice.
     *
     * @param array<string, mixed> $extra e.g. ['disk' => 's3', 'path' => '...', 'profile' => 'invoice']
     */
    public function store(Invoice $invoice, int $siteId, array $extra = []): Model;

    /** Remember where the generated file was saved. */
    public function attachFile(Model $record, string $disk, string $path): void;
}

<?php

namespace HashtagCms\Invoice\Models\Concerns;

use HashtagCms\Invoice\Data\Invoice;

/**
 * Shared by the plain model and the admin model, so both map the same table.
 */
trait RecordsInvoice
{
    public function initializeRecordsInvoice(): void
    {
        $this->guarded = [];
        $this->casts = array_merge($this->casts, [
            'payload' => 'array',
            'issued_at' => 'date',
            'due_at' => 'date',
            'site_id' => 'integer',
            'sequence' => 'integer',
        ]);
    }

    public function getTable()
    {
        return (string) config('hashtagcms-invoice.database.tables.invoices', 'invoices');
    }

    public function getConnectionName()
    {
        return config('hashtagcms-invoice.database.connection') ?: parent::getConnectionName();
    }

    /** Rebuild the full invoice from the stored snapshot. */
    public function toInvoice(): Invoice
    {
        return Invoice::fromArray((array) $this->payload);
    }
}

<?php

namespace HashtagCms\Invoice\Persistence;

use HashtagCms\Invoice\Contracts\InvoiceRepository;
use HashtagCms\Invoice\Data\Invoice;
use HashtagCms\Invoice\Exceptions\InvoiceException;
use HashtagCms\Invoice\Models\InvoiceRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Schema;

final class EloquentInvoiceRepository implements InvoiceRepository
{
    public function store(Invoice $invoice, int $siteId, array $extra = []): Model
    {
        $model = new InvoiceRecord();

        if (! Schema::connection($model->getConnectionName())->hasTable($model->getTable())) {
            throw InvoiceException::tableMissing($model->getTable());
        }

        $serial = $invoice->serial()->formatted;
        $exists = InvoiceRecord::withTrashed()->where('site_id', $siteId)->where('serial', $serial)->exists();
        if ($exists) {
            throw InvoiceException::duplicateSerial($serial);
        }

        $totals = $invoice->totals();

        try {
            return InvoiceRecord::create([
                'site_id' => $siteId,
                'serial' => $serial,
                'series' => $invoice->serial()->series,
                'sequence' => $invoice->serial()->sequence,
                'profile' => $extra['profile'] ?? null,
                'status' => $invoice->status(),
                'buyer_name' => $invoice->buyer()->name(),
                'buyer_email' => $invoice->buyer()->email(),
                'currency' => $invoice->currency()->code,
                'net_amount' => $totals->net->toDecimalString(),
                'tax_amount' => $totals->taxTotal->toDecimalString(),
                'total_amount' => $totals->total->toDecimalString(),
                'issued_at' => $invoice->date()->toDateString(),
                'due_at' => $invoice->dueDate()?->toDateString(),
                'payload' => $invoice->toArray(),
                'disk' => $extra['disk'] ?? null,
                'path' => $extra['path'] ?? null,
            ]);
        } catch (QueryException $e) {
            // Lost a race against another request issuing the same serial.
            if (in_array((string) $e->getCode(), ['23000', '23505'], true)) {
                throw InvoiceException::duplicateSerial($serial);
            }

            throw $e;
        }
    }

    public function attachFile(Model $record, string $disk, string $path): void
    {
        $record->forceFill(['disk' => $disk, 'path' => $path])->save();
    }
}

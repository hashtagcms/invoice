<?php

namespace HashtagCms\Invoice\Http\Controllers\Admin;

use HashtagCms\Invoice\Exceptions\InvoiceException;
use HashtagCms\Invoice\Numbering\SequenceAdmin;
use Illuminate\Http\Request;

/**
 * Invoices -> Numbering: current counter per series, with a guarded manual adjustment.
 */
class InvoiceSequenceController extends AdminInvoiceBaseController
{
    public function index($more = null, ?SequenceAdmin $sequences = null)
    {
        if (! $this->checkPolicy('read')) {
            return $this->deniedRead();
        }

        $sequences ??= app(SequenceAdmin::class);

        return htcms_invoice_view('sequences.index', [
            'rows' => $sequences->rows($this->siteId()),
            'siteId' => $this->siteId(),
        ]);
    }

    public function reset(Request $request, SequenceAdmin $sequences)
    {
        if (! $this->checkPolicy('edit')) {
            return $this->deniedWrite();
        }

        $data = $request->validate([
            'series' => ['required', 'string', 'max:64'],
            'value' => ['required', 'integer', 'min:0'],
        ]);

        try {
            $sequences->setCounter($this->siteId(), $data['series'], (int) $data['value']);
        } catch (InvoiceException $e) {
            return redirect()->back()->withErrors(['value' => $e->getMessage()])->withInput();
        }

        return redirect(htcms_admin_path('invoices/sequences'))->with('invoice_status', 'Counter updated.');
    }
}

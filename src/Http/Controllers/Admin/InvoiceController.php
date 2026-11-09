<?php

namespace HashtagCms\Invoice\Http\Controllers\Admin;

use HashtagCms\Invoice\Exceptions\InvoiceException;
use HashtagCms\Invoice\Http\Forms\InvoiceForm;
use HashtagCms\Invoice\InvoiceManager;
use HashtagCms\Invoice\Support\AdminAssets;
use HashtagCms\Invoice\Models\Admin\AdminInvoiceRecord;
use Illuminate\Http\Request;

/**
 * Invoices -> All Invoices: listing/search/delete come from the core CRUD base;
 * show and pdf are added here. Invoices are created from code, so there is no add/edit.
 */
class InvoiceController extends AdminInvoiceBaseController
{
    protected $dataFields = ['id', 'serial', 'buyer_name', 'currency', 'total_amount', 'status', 'issued_at'];

    protected $dataSource = AdminInvoiceRecord::class;

    protected $actionFields = ['delete'];

    protected $moreActionFields = [
        [
            'label' => 'View Invoice',
            'icon_css' => 'fa fa-eye',
            'action' => 'show',
            'action_append_field' => 'id',
        ],
        [
            'label' => 'Download PDF',
            'icon_css' => 'fa fa-file-pdf-o',
            'action' => 'pdf',
            'action_append_field' => 'id',
        ],
    ];

    /**
     * The "Add" button of the listing: a form to create an invoice from the admin.
     */
    public function create()
    {
        if (! $this->checkPolicy('edit')) {
            return $this->deniedWrite();
        }

        $invoices = app(InvoiceManager::class);
        $settings = $invoices->settings()->resolve(null, $this->siteId());

        return htcms_invoice_view('manage.create', [
            'currencies' => array_keys((array) $settings['currency']['definitions']),
            'templates' => array_keys((array) $settings['template']['templates']),
            'profiles' => array_keys((array) config('hashtagcms-invoice.profiles', [])),
            'defaults' => [
                'profile' => config('hashtagcms-invoice.default_profile'),
                'due_in' => $settings['defaults']['due_days'],
                'notes' => $settings['defaults']['notes'],
                'terms' => $settings['defaults']['terms'],
                'date' => now()->toDateString(),
            ],
            'storeUrl' => htcms_admin_path('invoices/manage/store'),
            'previewUrl' => htcms_admin_path('invoices/manage/preview'),
            'backUrl' => htcms_admin_path('invoices/manage'),
            'scriptUrl' => AdminAssets::url('invoice-form.js'),
            'styleUrl' => AdminAssets::url('invoice-admin.css'),
        ]);
    }

    /**
     * Issue the invoice: takes the next serial number and records it. The PDF is available from the listing.
     */
    public function store(Request $request, InvoiceForm $form)
    {
        if (! $this->checkPolicy('edit')) {
            return $this->deniedWrite();
        }

        $input = $form->clean($request->except(['_token']));
        $validator = $form->validator($input, $this->siteId());

        if ($validator->fails()) {
            return redirect()->back()->withErrors($validator)->withInput();
        }

        try {
            $record = $form->builder($input, $this->siteId())->persist();
        } catch (InvoiceException | \InvalidArgumentException $e) {
            return redirect()->back()->withErrors(['invoice' => $e->getMessage()])->withInput();
        }

        return redirect(htcms_admin_path('invoices/manage/show/' . $record->getKey()))
            ->with('invoice_status', 'Invoice ' . $record->serial . ' created.');
    }

    /**
     * Live totals for the form (JSON). Never uses up a serial number.
     */
    public function preview(Request $request, InvoiceForm $form)
    {
        if (! $this->checkPolicy('edit')) {
            return response()->json(['message' => 'Not authorized.'], 403);
        }

        $input = $form->clean($request->except(['_token']));
        $validator = $form->validator($input, $this->siteId());

        if ($validator->fails()) {
            return response()->json(['message' => $validator->errors()->first(), 'errors' => $validator->errors()], 422);
        }

        try {
            $totals = $form->builder($input, $this->siteId())->totals();
        } catch (InvoiceException | \InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json([
            'gross' => $totals->gross->format(),
            'discount' => $totals->lineDiscounts->add($totals->invoiceDiscount)->format(),
            'taxes' => array_map(fn (array $t) => ['label' => $t['label'], 'amount' => $t['amount']->format()], $totals->taxes),
            'shipping' => $totals->shipping->format(),
            'total' => $totals->total->format(),
            'lines' => array_map(fn ($l) => $l->total->format(), $totals->lines),
        ]);
    }

    public function show($id)
    {
        if (! $this->checkPolicy('read')) {
            return $this->deniedRead();
        }

        $record = AdminInvoiceRecord::findOrFail($id);

        return htcms_invoice_view('manage.show', [
            'record' => $record,
            'invoice' => $record->toInvoice(),
            'backUrl' => htcms_admin_path('invoices/manage'),
        ]);
    }

    /**
     * Render the stored snapshot as a document: inline by default, ?download=1 to download.
     */
    public function pdf(Request $request, InvoiceManager $invoices, $id)
    {
        if (! $this->checkPolicy('read')) {
            return $this->deniedRead();
        }

        $record = AdminInvoiceRecord::findOrFail($id);
        $result = $invoices->renderRecord($record);

        return $request->boolean('download') ? $result->download() : $result->stream();
    }
}

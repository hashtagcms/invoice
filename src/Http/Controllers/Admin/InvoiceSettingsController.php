<?php

namespace HashtagCms\Invoice\Http\Controllers\Admin;

use HashtagCms\Invoice\Settings\InvoiceSettings;
use HashtagCms\Invoice\Settings\SettingsForm;
use Illuminate\Http\Request;

/**
 * Invoices -> Settings: per-site overrides of the config file (seller, currency, numbering,
 * tax, PDF ...). Only keys in `settings.editable` can be saved.
 */
class InvoiceSettingsController extends AdminInvoiceBaseController
{
    public function index($more = null, ?InvoiceSettings $settings = null)
    {
        if (! $this->checkPolicy('read')) {
            return $this->deniedRead();
        }

        $settings ??= app(InvoiceSettings::class);
        $siteId = $this->siteId();
        $current = $settings->forSite($siteId);

        return htcms_invoice_view('settings.index', [
            'settings' => $current,
            'saved' => $settings->overrides($siteId),
            'editable' => $settings->editableKeys(),
            'currencies' => array_keys((array) ($current['currency']['definitions'] ?? [])),
            'templates' => array_keys((array) ($current['template']['templates'] ?? [])),
            'siteId' => $siteId,
            'styleUrl' => \HashtagCms\Invoice\Support\AdminAssets::url('invoice-admin.css'),
        ]);
    }

    public function store(Request $request, InvoiceSettings $settings, SettingsForm $form)
    {
        if (! $this->checkPolicy('edit')) {
            return $this->deniedWrite();
        }

        $siteId = $this->siteId();
        $input = $request->except(['_token']);
        $validator = $form->validator($input, $settings->forSite($siteId));

        if ($validator->fails()) {
            return redirect()->back()->withErrors($validator)->withInput();
        }

        $settings->save($siteId, $form->values($input));

        return redirect(htcms_admin_path('invoices/settings'))->with('invoice_status', 'Settings saved.');
    }
}

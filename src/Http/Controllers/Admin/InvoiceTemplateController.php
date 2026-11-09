<?php

namespace HashtagCms\Invoice\Http\Controllers\Admin;

use HashtagCms\Invoice\Exceptions\InvalidConfigurationException;
use HashtagCms\Invoice\InvoiceManager;
use HashtagCms\Invoice\Support\SampleInvoice;
use Illuminate\Support\Facades\View;

/**
 * Invoices -> Templates: the registered templates, each with a live preview on sample data.
 */
class InvoiceTemplateController extends AdminInvoiceBaseController
{
    public function index($more = null, ?InvoiceManager $invoices = null)
    {
        if (! $this->checkPolicy('read')) {
            return $this->deniedRead();
        }

        $invoices ??= app(InvoiceManager::class);
        $settings = $invoices->settings()->forSite($this->siteId());
        $default = (string) ($settings['template']['default'] ?? 'default');

        $templates = [];
        foreach ($invoices->templates()->all($settings) as $name => $view) {
            $templates[] = [
                'name' => $name,
                'view' => $view,
                'exists' => View::exists($view),
                'is_default' => $name === $default,
            ];
        }

        return htcms_invoice_view('templates.index', [
            'templates' => $templates,
            'previewBase' => htcms_admin_path('invoices/templates/preview'),
        ]);
    }

    public function preview(InvoiceManager $invoices, $name)
    {
        if (! $this->checkPolicy('read')) {
            return $this->deniedRead();
        }

        try {
            $html = SampleInvoice::apply($invoices->make()->siteId($this->siteId())->template((string) $name))->html();
        } catch (InvalidConfigurationException) {
            abort(404);
        }

        return response($html);
    }
}

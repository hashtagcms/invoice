<?php

namespace HashtagCms\Invoice\Tests\Fixtures;

use HashtagCms\Invoice\Http\Controllers\Admin\InvoiceController;
use HashtagCms\Invoice\Http\Controllers\Admin\InvoiceSettingsController;

class DenyingInvoiceController extends InvoiceController
{
    protected function checkPolicy($rights = '', $resource = null, $module = null)
    {
        return false;
    }
}

class DenyingSettingsController extends InvoiceSettingsController
{
    protected function checkPolicy($rights = '', $resource = null, $module = null)
    {
        return false;
    }
}

<?php

namespace HashtagCms\Invoice\Tests\Fixtures;

use HashtagCms\Invoice\Http\Controllers\Admin\InvoiceController;
use HashtagCms\Invoice\Http\Controllers\Admin\InvoiceSequenceController;
use HashtagCms\Invoice\Http\Controllers\Admin\InvoiceSettingsController;
use HashtagCms\Invoice\Http\Controllers\Admin\InvoiceTemplateController;

class AllowingInvoiceController extends InvoiceController
{
    use AllowsEverything;
}

class AllowingTemplateController extends InvoiceTemplateController
{
    use AllowsEverything;
}

class AllowingSettingsController extends InvoiceSettingsController
{
    use AllowsEverything;
}

class AllowingSequenceController extends InvoiceSequenceController
{
    use AllowsEverything;
}

<?php

namespace HashtagCms\Invoice\Models\Admin;

use HashtagCms\Core\Scopes\SiteScope;
use HashtagCms\Invoice\Models\Concerns\RecordsInvoice;
use HashtagCms\Models\AdminBaseModel;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * The invoices table as seen by the HashtagCMS admin listing (site-scoped).
 * Needs HashtagCMS core; the rest of the package never loads this class.
 */
class AdminInvoiceRecord extends AdminBaseModel
{
    use RecordsInvoice;
    use SoftDeletes;

    protected static function boot()
    {
        parent::boot();
        static::addGlobalScope(new SiteScope);
    }
}

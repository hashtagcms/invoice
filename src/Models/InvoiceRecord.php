<?php

namespace HashtagCms\Invoice\Models;

use HashtagCms\Invoice\Models\Concerns\RecordsInvoice;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * One finalised invoice. Works without HashtagCMS installed.
 */
class InvoiceRecord extends Model
{
    use RecordsInvoice;
    use SoftDeletes;
}

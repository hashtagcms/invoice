<?php

namespace HashtagCms\Invoice\Facades;

use Illuminate\Support\Facades\Facade;

/**
 * @method static \HashtagCms\Invoice\Builder\InvoiceBuilder make(?string $profile = null)
 * @method static \HashtagCms\Invoice\InvoiceManager extend(string $name, \Closure $factory)
 * @method static \HashtagCms\Invoice\Pdf\PdfResult renderRecord(\Illuminate\Database\Eloquent\Model $record, ?array $settings = null, ?string $driver = null)
 * @method static \HashtagCms\Invoice\Settings\InvoiceSettings settings()
 *
 * @see \HashtagCms\Invoice\InvoiceManager
 */
class Invoices extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return 'hashtagcms.invoice';
    }
}

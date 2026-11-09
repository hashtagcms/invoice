# Getting started

## Requirements

- PHP 8.3 or newer
- Laravel 10, 11, 12 or 13
- A PDF library for PDF output: `composer require dompdf/dompdf` (already present if you use `barryvdh/laravel-dompdf`)
- Optional: `bacon/bacon-qr-code` for the UPI QR code on Indian invoices, `hashtagcms/hashtagcms` for the admin module

## Install

```bash
composer require hashtagcms/invoice dompdf/dompdf
php artisan migrate
```

The migrations create three tables (`invoices`, `invoice_sequences`, `invoice_settings`). If HashtagCMS is installed, the same `migrate` also adds the **Invoices** menu to the admin.

Optional publishing:

```bash
php artisan hashtagcms-invoice:install            # config/hashtagcms-invoice.php
php artisan hashtagcms-invoice:install --views    # also the Blade templates, to restyle them
php artisan hashtagcms-invoice:install --lang     # also the label translations
```

You do not have to publish anything to start: the package ships working defaults.

## Your first invoice

```php
use HashtagCms\Invoice\Facades\Invoices;
use HashtagCms\Invoice\Data\{Buyer, InvoiceItem, Tax};

return Invoices::make()
    ->seller(['name' => 'Northwind Studio', 'address' => ['8 Canal Street', 'Amsterdam']])
    ->buyer(new Buyer(name: 'Bluebird BV', email: 'ap@bluebird.example'))
    ->currency('EUR')
    ->dueIn(14)
    ->addItem(InvoiceItem::make('Website redesign')->unitPrice(2400)->tax(Tax::percent('VAT', 21)))
    ->download();
```

`download()` issues the invoice (takes the next number, records it) and returns a PDF download response. Use `stream()` to show it in the browser, `pdf()` to get the bytes, or `save('s3')` to write it to a disk.

## Set your own details once

Put the seller (you) in `config/hashtagcms-invoice.php` instead of passing it every time:

```php
'seller' => [
    'name' => 'Northwind Studio',
    'address' => ['8 Canal Street', 'Amsterdam'],
    'email' => 'hello@northwind.example',
    'tax_id' => 'NL123456789B01',
],
'currency' => ['default' => 'EUR', /* definitions ... */],
```

With HashtagCMS installed you can also edit these per site under **Invoices → Invoice Settings**.

## Preview before you issue

Preview methods show the invoice without using up an invoice number:

```php
$builder = Invoices::make()->buyer(...)->addItem(...);

$builder->totals()->total->format();   // "2.904,00 €" (EUR: symbol after, comma decimals)
$builder->html();                      // the rendered page
$builder->preview()->serial();         // the number it WOULD get
```

The first output call (`pdf`, `stream`, `download`, `save`, `persist`) reserves the number. After that the builder is read-only.

## Where invoices go

Every issued invoice is recorded in the `invoices` table with a JSON snapshot, so it can be shown or re-rendered later exactly as issued:

```php
$record = \HashtagCms\Invoice\Models\InvoiceRecord::where('serial', 'INV-00042')->first();
return Invoices::renderRecord($record)->download();
```

## Next

- The full list of builder methods: [03 Builder API](03-builder-api.md)
- Indian GST invoice: [09 Sales, purchases and GST](09-sales-and-purchases.md)
- Something looks wrong: [10 Troubleshooting](10-troubleshooting.md)

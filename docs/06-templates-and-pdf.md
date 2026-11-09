# Templates and PDF

## Built-in templates

| Name | Use |
|---|---|
| `default` | a clean invoice with logo, parties, items, totals, notes |
| `minimal` | compact, text first |
| `gst` | Indian GST tax invoice (see [09](09-sales-and-purchases.md)) |

Choose one with `->template('minimal')`, per document type in a profile, or per site in Invoice Settings.

![Default template](../art/sample-default-invoice.png)

## Your own template

```bash
php artisan make:invoice-template modern        # resources/views/invoices/modern.blade.php
```

Register it, then use it:

```php
'template' => ['templates' => ['default' => '...', 'modern' => 'invoices.modern']],
```

To change a built-in template instead, publish them: `php artisan hashtagcms-invoice:install --views` (they land in `resources/views/vendor/hashtagcms-invoice`).

## What a template receives

`$invoice` (`Data\Invoice`) and `$labels` (array). All maths is done; a template only prints.

```blade
{{ $labels['title'] }} {{ $invoice->serial() }}
{{ $invoice->formatDate($invoice->date()) }}

@foreach ($invoice->lines() as $line)
    {{ $line['item']->getTitle() }}
    {{ $invoice->formatQuantity($line['item']->getQuantity()) }}
    {{ $invoice->money($line['totals']->total) }}
@endforeach

{{ $invoice->money($invoice->totals()->total) }}
```

Member list: [03 Builder API](03-builder-api.md#data-objects). Use `{{ }}` (escaped) for anything a user typed; use `{!! nl2br(e($text)) !!}` for multi-line text.

Partials you can reuse: `hashtagcms-invoice::partials.party`, `.items`, `.totals`, `.notes`, `.styles`.

### Look and feel

`template.options` in the config holds the accent colour and muted colour used by the `gst` template (`$invoice->style('accent')`). `pdf.margins` and `pdf.font` are exposed as `$invoice->margins()` and `$invoice->font()`.

## Labels and languages

Fixed text comes from `resources/lang/en/invoice.php` (publish with `--lang`). Add a language by creating `resources/lang/vendor/hashtagcms-invoice/<locale>/invoice.php`, then `->locale('de')` or set `formats.locale`. Override single labels with the config `labels`, in a profile, or `->label('total', 'Amount due')`.

The total in words is English only. Currency unit names ("Rupees", "Paise") come from `currency.definitions`.

## PDF drivers

| Driver | Output |
|---|---|
| `dompdf` (default) | PDF via `dompdf/dompdf` |
| `html` | the rendered HTML (previews, e-mail bodies, tests) |
| your own | implement `PdfDriverContract`, see [07](07-extending.md) |

Select with `->pdfDriver('html')` or `pdf.driver`. Paper and orientation: `->paper('letter', 'landscape')`, `pdf.paper`, `pdf.orientation`.

## Fonts

dompdf's built-in Helvetica has no ₹ glyph, so the package defaults to **DejaVu Sans** (`pdf.font`), which ships with dompdf and covers ₹ € £ ¥ and most Latin, Cyrillic and Greek text. For other scripts (Chinese, Japanese, Arabic, Devanagari) install a font with dompdf, then set `pdf.font` to its family name. See the dompdf documentation for `load_font`.

## Images

Use `data:` URIs for the logo, signature and QR (the package does this for the QR). dompdf can also read local files inside its `chroot`; set `pdf.drivers.dompdf.options.chroot` if you use file paths. Remote images are off by default (`isRemoteEnabled => false`).

## File names and storage

`pdf.filename` (default `{serial}.{ext}`) and `storage.path` (default `invoices/{year}/{filename}`) accept `{serial} {series} {sequence} {year} {month} {day}` (`{ext}` in file names, `{filename}` in paths). Names are sanitised and paths cannot contain `..`.

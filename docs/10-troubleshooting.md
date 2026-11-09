# Troubleshooting

## `?` instead of ₹ (or another symbol) in the PDF

The font has no glyph for it. The package uses DejaVu Sans by default, which has ₹ € £ ¥. If you changed `pdf.font`, or an invoice shows `?`, set `pdf.font` to `DejaVu Sans` (Invoice Settings → Document → Font). Invoices stored before a font was configured are rendered with the configured font automatically.

## "Invalid configuration for 'x.y': the setting is missing"

A key is missing from your published `config/hashtagcms-invoice.php` (usually after an upgrade). Add the key shown, copying its default from the package config. The package never invents a value in code.

## "The 'invoices' table does not exist. Run `php artisan migrate`"

Run `php artisan migrate`. Or set `persistence.enabled` to `false` if you do not want invoices recorded (the admin listing needs them), and use a counter store that needs no table (`serial.store`).

## "An invoice with serial number 'X' already exists for this site"

Serial numbers are unique per site, soft-deleted invoices included. You used `->serial('X')` or `->sequence(n)` twice, or lowered the counter in **Invoice Numbering** (which is refused below the highest recorded number). Let the counter issue numbers.

## "with serial.reset 'yearly' the format must contain {year}"

A counter that restarts each year or month must show the period in the number, otherwise `INV-00001` would repeat. Add `{year}` (and `{month}` for monthly) to `serial.format`, for example `{series}{delimiter}{year}{delimiter}{sequence}`.

## "Cannot work out GST: ..."

Automatic GST needs the seller's state (GSTIN or `seller.state_code`), the place of supply (`->placeOfSupply('09-UTTARPRADESH')`, or the buyer's GSTIN), and a rate (item `gst_rate`, HSN table, or the default). The message says which one is missing. No invoice number is used. See [09](09-sales-and-purchases.md).

## The UPI QR code does not appear

- `bacon/bacon-qr-code` is not installed: `composer require bacon/bacon-qr-code`.
- The invoice currency is not INR (UPI is INR only).
- `seller.upi` is empty. The UPI id is still printed without the QR.

## Numbers jump after an error

If a PDF fails to render after the number was drawn, retrying the **same builder** reuses that number. Creating a new builder takes the next one, leaving a gap. Validation errors never use a number.

## "The 'dompdf' PDF driver needs the 'dompdf/dompdf' package"

`composer require dompdf/dompdf`.

## The admin form looks unstyled or broken

The admin loads its stylesheet and script from `admin/invoices/manage/asset/...`. If that route is blocked (a firewall rule, a cached route list), run `php artisan route:clear` and hard-refresh the page.

## Totals are one cent off from my calculator

Set `calculation.rounding.scope` to `total` to round once at the end instead of per line, or change `calculation.rounding.mode`. See [04](04-calculation-rules.md).

## Two requests got the same number

They cannot with the default `database` counter (it increments under a row lock) and the unique `(site_id, serial)` index. If you switched to the `cache` store, a cache flush restarts the numbering; use `database` for real invoices.

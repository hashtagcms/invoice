# Configuration

`config/hashtagcms-invoice.php` is fully commented. Publish it with `php artisan hashtagcms-invoice:install`.

## Precedence

```
config file  <  per-site settings saved in the admin  <  profile  <  fluent setters on the builder
```

- **Per-site settings**: the admin *Invoice Settings* page writes to the `invoice_settings` table. Only keys listed in `settings.editable` can be saved; anything else is rejected.
- **Profile**: `Invoices::make('quotation')` merges `profiles.quotation` over everything above it. Use profiles for quotations, credit notes, or a second company.
- **Fluent setters**: `->currency('EUR')`, `->taxMode('inclusive')`, or `->with('pdf.margins', [...])` for any key.

Maps are merged key by key; lists (address lines) are replaced whole.

## Main sections

| Key | What it controls |
|---|---|
| `seller` | Issuer: name, address, email, phone, `tax_id`, `logo`, `custom_fields`, and for payment blocks `bank`, `upi`, `qr`, `signature`, `signatory`, `state_code` |
| `defaults` | Due days, notes, terms, footer, status, `copy_label` |
| `currency` | Default currency and the definitions: symbol, decimals, position, separators, spacing, and for the total in words `name`, `name_one`, `minor_name`, `minor_name_one`, `number_system` (`international` or `indian`) |
| `formats` | Date format, quantity decimals, timezone, locale |
| `serial` | Format tokens, prefix, series, delimiter, start, padding, restart policy, counter store |
| `calculation` | Tax mode/order, compound default, rounding mode/scope, negative totals |
| `labels` | Text overrides (defaults live in `resources/lang`) |
| `tax` | Automatic taxes: `rule` (null or a name from `rules`) and `rules` (the `gst` rule: `default_rate`, `rates` by HSN prefix, `labels`) |
| `pdf` | Driver, paper, orientation, margins, font (default DejaVu Sans), file name pattern |
| `template` | Default template, the name => view map, and `options` (accent and muted colours) |
| `storage` | Disk, path pattern, visibility for `->save()` |
| `persistence` | Record finalised invoices (`enabled`, `auto_persist`) |
| `settings` | Where per-site settings live and which keys are editable |
| `admin` | Admin module: on/off, middleware, route prefix |
| `database` | Connection and table names |
| `profiles` | Named override sets: `invoice`, `quotation`, `credit_note`, `debit_note`, `self_invoice`, `gst` |
| `site_id`, `default_profile`, `enabled`, `events` | the default site, the profile used by `make()`, a master switch, event dispatching |

## Numbering

Format tokens: `{prefix} {series} {delimiter} {sequence} {year} {month} {day}`.

`serial.reset` can restart the counter `yearly` or `monthly`. The format must then contain `{year}` (and `{month}` for monthly), otherwise `INV-00001` would be issued again in the new period. The package refuses that combination, both in config and in the admin form.

### Counter stores

- `database` (default): increments under a row lock inside a transaction. Two requests can never get the same number (verified with 12 parallel processes drawing 480 numbers).
- `cache`: fast, but flushing the cache restarts numbering. Use only if you accept that.
- `array`: for tests.
- Your own: implement `Contracts\SequenceStore` and register it under `serial.stores`.

On top of the counter, `invoices` has a unique index on `(site_id, serial)` (soft-deleted rows included), so a duplicate can never be recorded.

## File names and paths

`pdf.filename` and `storage.path` accept `{serial} {series} {sequence} {year} {month} {day} {ext}`; `storage.path` also accepts `{filename}`. File names are sanitised and paths cannot contain `..`.

## Profiles

A profile is a set of overrides applied over the config and saved settings:

```php
'profiles' => [
    'invoice' => [],
    'quotation' => ['serial' => ['series' => 'QTN'], 'labels' => ['title' => 'Quotation']],
    'proforma' => ['serial' => ['series' => 'PF'], 'labels' => ['title' => 'Proforma Invoice'], 'template' => ['default' => 'minimal']],
],
```

Use `Invoices::make('proforma')`. Each profile has its own number series.

## Automatic taxes

```php
'tax' => [
    'rule' => null,                       // 'gst' to apply it to every invoice, or switch it on per profile / per site
    'rules' => ['gst' => ['resolver' => GstTaxResolver::class, 'default_rate' => 18, 'rates' => [], 'labels' => [...]]],
],
```

See [09](09-sales-and-purchases.md#automatic-gst). Add your own rule under `rules` with a `resolver` class implementing `Contracts\TaxRule`.

## Editable in the admin

`settings.editable` lists the keys Invoice Settings may save per site (seller details, bank, UPI, currency, formats, numbering, calculation, defaults, paper, font, file name, template, automatic GST). Anything else, such as driver classes, repositories or middleware, can only be changed in the config file.

## Environment variables

`HASHTAGCMS_INVOICE_ENABLED`, `..._SITE_ID`, `..._SELLER_NAME`, `..._CURRENCY`, `..._SEQUENCE_STORE`, `..._PDF_DRIVER`, `..._DISK`, `..._PERSIST`, `..._SETTINGS_STORE`, `..._ADMIN`, `..._ROUTE_PREFIX`, `..._DB_CONNECTION`.

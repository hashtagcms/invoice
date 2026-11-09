# Builder API

`Invoices::make(?string $profile = null)` returns an `InvoiceBuilder`. A **profile** is a named override set from `profiles` in the config (`invoice`, `quotation`, `credit_note`, `debit_note`, `self_invoice`, `gst`, or your own).

Setters return the builder. After an output method has run the builder is read-only: a further setter throws `InvoiceException`.

## Setters

| Method | Purpose |
|---|---|
| `siteId(int)` | site for numbering, settings and the stored record |
| `seller(PartyContract\|array)`, `buyer(PartyContract\|array)` | parties; the seller defaults to `seller` in settings |
| `currency(string)` | currency code from `currency.definitions` |
| `date(DateTimeInterface\|string)` | invoice date (default now, in `formats.timezone`) |
| `dueDate(...)`, `dueIn(int $days)` | due date; default from `defaults.due_days` |
| `addItem(InvoiceItemContract\|array)`, `addItems(iterable)` | lines |
| `discount(DiscountContract\|array)` | invoice-level discount; several are applied in order |
| `tax(TaxContract\|array)` | invoice-level tax, applied to every line |
| `shipping(float\|int\|string)` | untaxed shipping charge |
| `series(string)`, `sequence(int)`, `serial(string)` | numbering: another series, a chosen sequence value, or an exact serial (no counter used) |
| `notes()`, `terms()`, `footer()`, `logo()`, `status()`, `meta(array)` | text and extras |
| `label(string $key, string $text)`, `locale(?string)` | wording overrides, language |
| `placeOfSupply(?string)`, `shippingAddress(array\|string\|null)`, `copyLabel(?string)` | GST-style extras (copy label: `null` = default, `''` = none) |
| `template(string)`, `paper(string, ?string $orientation)`, `orientation()` | document look |
| `pdfDriver(string)`, `filename(string)`, `disk(string)`, `path(string)` | output |
| `dateFormat(string)` | PHP date format |
| `taxMode('exclusive'\|'inclusive')`, `taxOrder('after_discount'\|'before_discount')`, `compoundTaxes(bool)`, `rounding(string $mode, ?string $scope)` | calculation rules |
| `with(string $dottedKey, mixed $value)` | override any setting for this invoice, e.g. `with('pdf.margins', ['top' => '20mm'])`, `with('seller.upi', 'shop@bank')` |

All values are validated early: an unknown currency, template, profile, driver or tax rule is reported before a number is used.

## Preview (never uses a serial number)

| Method | Returns |
|---|---|
| `settings()` | the fully resolved settings array |
| `totals()` | `InvoiceTotals` |
| `preview()` | `Data\Invoice` as it would be issued now (the serial shown is the next one, not reserved) |
| `html()` | the rendered HTML |
| `toArray()` | the JSON-safe snapshot |

## Output (issues the invoice)

| Method | Does |
|---|---|
| `pdf()` | renders; returns `PdfResult` (`bytes()`, `filename()`, `mimeType()`, `stream()`, `download()`, `save()`) |
| `stream(?string $filename)` | inline HTTP response |
| `download(?string $filename)` | attachment HTTP response |
| `save(?string $disk, ?string $path)` | writes to a disk; returns the path. Path tokens: `{serial} {series} {sequence} {year} {month} {day} {filename}` |
| `persist()` | records the invoice without rendering; returns the `InvoiceRecord` |
| `isFinal()`, `record()` | state |

Calling several output methods on one builder issues **one** number and records **one** row. If rendering fails after the number was drawn, retrying the same builder reuses that number.

By default every output method records the invoice (`persistence.auto_persist`). A duplicate serial is refused (`InvoiceException`).

## Manager and facade

| Call | Purpose |
|---|---|
| `Invoices::make($profile)` | start an invoice |
| `Invoices::extend($name, Closure)` | register a PDF driver at runtime |
| `Invoices::renderRecord($record, ?array $settings, ?string $driver)` | render a stored invoice again |
| `Invoices::settings()` | the `InvoiceSettings` service (`resolve`, `forSite`, `save`) |

## Data objects

| Class | Notes |
|---|---|
| `Party` / `Buyer` / `Seller` | `name, address (lines), email, phone, taxId, customFields`; `fromArray()` |
| `InvoiceItem` | fluent: `make($title)->description()->unitPrice()->quantity()->unit()->discount()->tax()->taxes()->meta()`. `meta` keys used by templates and rules: `hsn`, `gst_rate`. |
| `Discount` | `Discount::percent(10)`, `Discount::fixed(5, 'Label')` |
| `Tax` | `Tax::percent('VAT', 21)`, `Tax::fixed('Eco fee', 1.5)`, optional third argument `compound` |
| `Money` | integer minor units + `Currency`: `add`, `subtract`, `multiply`, `format()`, `toFloat()`, `toDecimalString()` |
| `Currency` | symbol, decimals, position, separators, unit names, number system |
| `InvoiceTotals` | `gross, lineDiscounts, invoiceDiscount, invoiceDiscounts, net, taxes (breakdown), taxTotal, shipping, total, lines` |
| `LineTotals` | `gross, discount, invoiceDiscount, net, taxes, taxTotal, total` |
| `Data\Invoice` | the resolved invoice. Members: `serial() seller() buyer() currency() date() dueDate() items() lines() totals() notes() terms() footer() logo() template() labels() label($k) dateFormat() quantityDecimals() paper() orientation() margins() font() status() meta() locale() taxInclusive() payment() bank() upi() qrCode() signature() signatory() style($k) placeOfSupply() shippingAddress() copyLabel() amountInWords() totalQuantity() money($m) formatDate() formatQuantity()`, `toArray()`, `Invoice::fromArray()` |

## Events

| Event | When |
|---|---|
| `InvoiceRendering($invoice)` | before the HTML is rendered (also for previews) |
| `InvoiceGenerated($invoice, $result)` | a final invoice was rendered |
| `InvoiceSaved($invoice, $disk, $path)` | the document was written to a disk |

Switch off with `'events' => false`.

## Exceptions

All extend `Exceptions\InvoiceException`. `InvalidConfigurationException` means a setting is missing or wrong (the message names the key); `MissingPdfDriverException` means the PDF library is not installed.

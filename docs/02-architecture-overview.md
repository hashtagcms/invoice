# Architecture overview

## The flow

```
Invoices::make('profile')                  InvoiceManager (facade target, service locator)
      |
      v
 InvoiceBuilder  ------ settings -------->  InvoiceSettings
 (fluent, mutable)                           config file < per-site settings < profile < fluent setters
      |
      | totals() / preview() / html()        (never use a serial number)
      | pdf() / stream() / download() / save() / persist()   (finalise: issue the number once)
      v
 TotalsCalculator  ->  InvoiceTotals / LineTotals     all maths, integer minor units
 TaxRule (optional)    automatic taxes for lines without their own (GST)
 SerialNumberGenerator + SequenceStore                the number, drawn last
      |
      v
 Data\Invoice  (immutable, fully resolved)  <--  JSON snapshot  -->  InvoiceRecord (invoices table)
      |
      v
 InvoiceRenderer:  TemplateResolver -> Blade view -> HTML -> PdfDriver -> PdfResult (stream / download / save)
```

## Principles

1. **Nothing is hardcoded.** Every default is in the config file; a missing key raises an error naming the key (`Support\Config::need`).
2. **Money is integer minor units.** `Data\Money` holds cents; floats are only used inside the calculator and are rounded with a defined rule.
3. **The page always adds up.** `total = net + tax + shipping`, whatever the settings.
4. **A number is only used when an invoice is issued, and only after everything else succeeded.** Validation, tax rules, templates and currencies are checked first; the serial is drawn last.
5. **Everything replaceable is behind a contract** and bound from config.

## Namespaces

| Namespace | Contents |
|---|---|
| `HashtagCms\Invoice` | `InvoiceManager`, the service provider |
| `...\Builder` | `InvoiceBuilder` |
| `...\Data` | `Invoice`, `InvoiceItem`, `Party` (`Buyer`, `Seller`), `Discount`, `Tax`, `Money`, `Currency`, `SerialNumber`, `InvoiceTotals`, `LineTotals` |
| `...\Contracts` | the interfaces below |
| `...\Calculation` | `TotalsCalculator`, `Rounder` |
| `...\Tax` | `GstTaxResolver`, `TaxedItem` |
| `...\Numbering` | `DefaultSerialNumberGenerator`, the sequence stores, `SequenceAdmin` |
| `...\Rendering` | `InvoiceRenderer`, `Labels`, `ConfigTemplateResolver` |
| `...\Pdf` | `PdfManager`, `PdfResult`, `PdfOptions`, drivers |
| `...\Settings` | `InvoiceSettings`, the settings stores, `SettingsForm` |
| `...\Persistence`, `...\Models` | `EloquentInvoiceRepository`, `InvoiceRecord`, `Admin\AdminInvoiceRecord` |
| `...\Http` | admin controllers and the create-invoice form |
| `...\Support` | `Config`, `Arr`, `Tokens`, `AmountInWords`, `UpiQr`, `ConfigCurrencyResolver`, `InvoiceModuleRegistry` |

## Contracts

| Contract | Responsibility | Default | Config key |
|---|---|---|---|
| `PartyContract` | a buyer or seller | `Data\Party` | |
| `InvoiceItemContract` | a line | `Data\InvoiceItem` | |
| `DiscountContract`, `TaxContract` | a discount, a tax | `Data\Discount`, `Data\Tax` | |
| `TaxRule` | automatic taxes for a line | `Tax\GstTaxResolver` | `tax.rule`, `tax.rules` |
| `SerialNumberGenerator` | format and draw numbers | `DefaultSerialNumberGenerator` | `serial.generator` |
| `SequenceStore` | the atomic counter | database store | `serial.store` |
| `CurrencyResolver` | code to `Currency` | `ConfigCurrencyResolver` | `currency.resolver` |
| `TemplateResolver` | name to Blade view | `ConfigTemplateResolver` | `template.resolver` |
| `PdfDriverContract` | HTML to document bytes | `DompdfDriver`, `HtmlDriver` | `pdf.drivers` |
| `InvoiceRepository` | record an issued invoice | `EloquentInvoiceRepository` | `persistence.repository` |
| `SettingsStore` | per-site setting overrides | database store | `settings.store` |
| `InvoiceContract` | read-only invoice shape | `Data\Invoice` | |

## Database tables

| Table | Purpose |
|---|---|
| `invoices` | one row per issued invoice: serial, buyer, amounts, dates, `payload` JSON snapshot, soft deletes. Unique on `(site_id, serial)`, deleted rows included. |
| `invoice_sequences` | counters, one row per site, series and period |
| `invoice_settings` | per-site setting overrides saved from the admin |

Table names and the connection are configurable under `database` in the config.

## Multi-site

Invoices, counters and saved settings are all per site. `->siteId($id)` selects the site for code; the admin uses the site you are working in.

# Changelog

All notable changes to `hashtagcms/invoice` are documented here. This project
adheres to [Semantic Versioning](https://semver.org/).

## [Unreleased]

### Added
- Fluent `Invoices::make()` builder with profiles, preview methods that never consume a serial number, and output methods (`pdf`, `stream`, `download`, `save`, `persist`).
- Contracts and DTOs: `PartyContract`, `InvoiceItemContract`, `DiscountContract`, `TaxContract`, `SerialNumberGenerator`, `SequenceStore`, `CurrencyResolver`, `TemplateResolver`, `PdfDriverContract`, `InvoiceRepository`, `SettingsStore`.
- Integer-money calculator: line and invoice discounts, exclusive and inclusive tax, compound and fixed taxes, five rounding modes, per-line or total rounding scope.
- Database-backed numbering (row-locked, no duplicates), optional yearly/monthly restart, per-site and per-series counters.
- PDF drivers: dompdf and html; `Invoices::extend()` for your own.
- Blade templates `default` and `minimal`, translatable labels, `make:invoice-template`, `hashtagcms-invoice:install`.
- Persistence of finalised invoices with a JSON snapshot; `Invoices::renderRecord()`.
- Per-site settings saved from the admin, layered over the config file.
- HashtagCMS admin module: All Invoices (listing, create form with live totals, view, PDF), Templates, Settings, Numbering.
- `gst` template and profile: Indian tax invoice layout (HSN, rate, taxable value, tax amount, place of supply, shipping address, bank details, UPI QR, signature, total in words, copy label). Profiles `debit_note` and `self_invoice`.
- Automatic GST (`Tax\GstTaxResolver`, contract `TaxRule`): IGST or CGST + SGST from the seller's and the place of supply's state, rate from the item, an HSN table or a default; editable per site; never guesses.
- Currency unit names and number system (international or Indian lakh/crore) for the total in words.
- Default PDF font DejaVu Sans, so ₹ € £ ¥ print instead of `?`.
- Events: `InvoiceRendering`, `InvoiceGenerated`, `InvoiceSaved`.

### Fixed
- **Fresh installs no longer fail in the module migration.** It gave user 1 a permission row before any user existed, so on a fresh install the foreign key failed and `php artisan migrate` stopped. The row is now added only when user 1 exists (admins see every module anyway).

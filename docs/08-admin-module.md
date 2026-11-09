# HashtagCMS admin module

The admin screens share one look and need no theme changes: the create form and the settings page load their own small stylesheet and script from the package.

When `hashtagcms/hashtagcms` is installed, `php artisan migrate` registers an **Invoices** menu and the package loads its routes. Without HashtagCMS nothing is registered and the package is a plain library.

## Menu

| Module | Route | What it does |
|---|---|---|
| All Invoices | `admin/invoices/manage` | Listing and search (core CRUD), **create an invoice** (Add button), view it, download its PDF, delete (soft delete; the serial stays reserved) |
| Invoice Templates | `admin/invoices/templates` | Registered templates with a live preview on sample data (never touches the counter) |
| Invoice Settings | `admin/invoices/settings` | Per-site seller, currency, formats, numbering, tax/rounding, PDF and defaults |
| Invoice Numbering | `admin/invoices/sequences` | Counter per series; set it safely |

Everything is per site: invoices, settings and counters follow the site selected in the admin.

## Creating an invoice in the admin

**All Invoices → Add** opens a form: document type (invoice, quotation, `gst` ...), buyer, shipping address, place of supply, currency (blank = the document type's default), date, due days, template, any number of item rows (HSN, price, quantity, unit, discount, one tax each), an invoice-level discount, shipping, notes and terms. Totals update live as you type (from the server, using the same calculator as the saved invoice). Saving takes the next invoice number, records the invoice and opens it; the PDF is one click away. Seller, numbering and tax rules come from Invoice Settings. Validation errors and calculation errors (for example a negative total) are shown on the form and never use up a number.

## How it plugs in

Same pattern as the other HashtagCMS packages (see `hashtagcms-workflows`):

- `Support/InvoiceModuleRegistry` lists the modules; the migration `..._add_invoice_modules_to_cms_modules` upserts them into `cms_modules` (by `controller_name`, parents resolved to real ids, `package = hashtagcms-invoice`) and grants user 1 access in `cms_permissions`. Re-running it updates instead of duplicating; `down()` removes only its own rows. It does nothing if `cms_modules` does not exist.
- `routes/web.php` uses `admin.route_prefix` (default `{admin base_path}/invoices`) and `admin.middleware`.
- Controllers extend core's `BaseAdminController`; permission checks use core's `checkPolicy`.
- `AdminInvoiceRecord` is the site-scoped model for the same `invoices` table.

Turn it off with `'admin' => ['enabled' => false]`.

## Safety notes

- Settings: only keys in `settings.editable` can be saved. Driver classes, repositories and middleware cannot be changed from the admin.
- A yearly/monthly restart without `{year}`/`{month}` in the format is rejected.
- Numbering: the counter cannot be set below the highest number already recorded for the period (it would issue duplicates). A blank prefix or delimiter needs the explicit "Leave blank" tick, because empty form input means "use the config file".
- PDFs in the admin are rendered from the stored snapshot, so they match what was issued.

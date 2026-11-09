# Testing

```bash
composer install
vendor/bin/phpunit
```

The suite uses PHPUnit with Orchestra Testbench and an in-memory SQLite database (the `Unit` and `Feature` suites in `phpunit.xml`).

## What is covered

| Area | Tests |
|---|---|
| Money, currency, rounding | exact conversion, float noise, formats for every currency style |
| Calculator | every discount, tax mode, order, compound and fixed taxes, all rounding modes and scopes; a randomised test builds 400 invoices and checks the totals always add up |
| Numbering | formats and tokens, padding, restart policies, stores (array, cache, database), no repeats |
| Settings | precedence, per-site, editable keys, the admin form's validation |
| Builder | preview versus issue, one number per invoice, failures that never use a number, profiles, sites |
| Rendering | every template, escaping of user text, labels, languages, currencies |
| PDF | real PDFs with dompdf, symbols printed, one page for the GST sample, QR, fonts |
| Persistence | snapshots, duplicate serials, deletes, re-rendering old snapshots |
| GST | state rules, rate precedence, error cases, CGST equals SGST on every random line |
| Admin | migration into `cms_modules`, routes, every page, the create form, settings, numbering, permissions |
| Console, provider | commands, bindings, custom contracts |

The admin tests need `hashtagcms/hashtagcms` (a dev dependency) and skip themselves when it is not installed.

## Extra checks worth running

- **Parallel numbering**: many processes drawing numbers from one database never repeat or skip. The database counter was checked with 12 processes drawing 480 numbers. On MySQL or PostgreSQL the same code uses real row locks; run your own parallel check there.
- **Laravel versions**: the suite was run against Laravel 10, 11, 12 and 13.

## Writing tests for your app

Use the `html` driver so tests do not need dompdf, and `serial()` for fixed numbers:

```php
config(['hashtagcms-invoice.pdf.driver' => 'html']);

$invoice = Invoices::make()->serial('TEST-1')->buyer(...)->addItem(...)->preview();

$this->assertSame(11800, $invoice->totals()->total->amount);   // minor units
```

`Money::amount` is an integer in minor units, so assertions are exact.

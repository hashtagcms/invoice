<?php

use HashtagCms\Invoice\Numbering\DefaultSerialNumberGenerator;
use HashtagCms\Invoice\Pdf\Drivers\DompdfDriver;
use HashtagCms\Invoice\Pdf\Drivers\HtmlDriver;
use HashtagCms\Invoice\Persistence\EloquentInvoiceRepository;
use HashtagCms\Invoice\Rendering\ConfigTemplateResolver;
use HashtagCms\Invoice\Support\ConfigCurrencyResolver;
use HashtagCms\Invoice\Tax\GstTaxResolver;

/*
|--------------------------------------------------------------------------
| HashtagCMS Invoice
|--------------------------------------------------------------------------
| Every value the package uses is read from here (or from the per-site
| overrides saved in the admin Settings page, or from a fluent setter on the
| builder). Precedence, lowest to highest:
|
|   this file  <  admin/database settings (per site)  <  profile  <  fluent setters
|
| Nothing (currency, symbol, date format, numbering, paper, template, tax rules,
| labels ...) is hardcoded in the package source.
*/

return [
    'enabled' => env('HASHTAGCMS_INVOICE_ENABLED', true),

    /**
     * Site used when no site is given to the builder (Invoices::make()->siteId(2)).
     * Numbering, saved settings and stored invoices are all kept per site.
     */
    'site_id' => (int) env('HASHTAGCMS_INVOICE_SITE_ID', 1),

    /**
     * Profile used by Invoices::make() when none is given. A profile is a named
     * set of overrides (see "profiles" at the bottom), e.g. quotations or credit notes.
     */
    'default_profile' => 'invoice',

    /**
     * Database settings for the tables the package owns. `connection` null = default.
     */
    'database' => [
        'connection' => env('HASHTAGCMS_INVOICE_DB_CONNECTION', null),
        'tables' => [
            'invoices' => 'invoices',
            'sequences' => 'invoice_sequences',
            'settings' => 'invoice_settings',
        ],
    ],

    /**
     * Seller (issuer) used when ->seller() is not called. Any PartyContract or
     * array with these keys is accepted by the fluent API.
     */
    'seller' => [
        'name' => env('HASHTAGCMS_INVOICE_SELLER_NAME'),
        'address' => [],            // list of lines
        'email' => null,
        'phone' => null,
        'tax_id' => null,
        'logo' => null,             // absolute path or data: URI; rendered by templates
        'custom_fields' => [],      // label => value, shown under the party block

        // Printed by templates that have a payment block (the `gst` template does).
        'bank' => [],               // label => value, e.g. ['Bank' => 'YES BANK', 'Account #' => '...', 'IFSC' => '...']
        'state_code' => null,       // two-digit GST state code, if the seller has no GSTIN to read it from
        'upi' => null,              // UPI id; a payment QR is drawn when bacon/bacon-qr-code is installed (INR only)
        'qr' => null,               // or your own QR image (data: URI / absolute path); wins over `upi`
        'signature' => null,        // image of the authorised signatory / stamp (data: URI or absolute path)
        'signatory' => null,        // text under the signature, e.g. the company name
    ],

    /**
     * Values applied when the builder does not set them.
     */
    'defaults' => [
        'due_days' => null,         // int days after the invoice date, or null for no due date
        'notes' => null,
        'terms' => null,
        'footer' => null,
        'status' => 'issued',
        'copy_label' => null,       // e.g. "ORIGINAL FOR RECIPIENT"
    ],

    'currency' => [
        'default' => env('HASHTAGCMS_INVOICE_CURRENCY', 'USD'),
        'resolver' => ConfigCurrencyResolver::class,
        // position: before|after. space: put a space between symbol and number.
        // name / name_one / minor_name / minor_name_one: plural and singular unit names for the total in words.
        // number_system: international (thousand, million) or indian (thousand, lakh, crore).
        'definitions' => [
            'USD' => ['symbol' => '$', 'decimals' => 2, 'position' => 'before', 'thousands' => ',', 'decimal_point' => '.', 'space' => false, 'name' => 'Dollars', 'name_one' => 'Dollar', 'minor_name' => 'Cents', 'minor_name_one' => 'Cent', 'number_system' => 'international'],
            'EUR' => ['symbol' => '€', 'decimals' => 2, 'position' => 'after', 'thousands' => '.', 'decimal_point' => ',', 'space' => true, 'name' => 'Euros', 'name_one' => 'Euro', 'minor_name' => 'Cents', 'minor_name_one' => 'Cent', 'number_system' => 'international'],
            'GBP' => ['symbol' => '£', 'decimals' => 2, 'position' => 'before', 'thousands' => ',', 'decimal_point' => '.', 'space' => false, 'name' => 'Pounds', 'name_one' => 'Pound', 'minor_name' => 'Pence', 'minor_name_one' => 'Penny', 'number_system' => 'international'],
            'INR' => ['symbol' => '₹', 'decimals' => 2, 'position' => 'before', 'thousands' => ',', 'decimal_point' => '.', 'space' => false, 'name' => 'Rupees', 'name_one' => 'Rupee', 'minor_name' => 'Paise', 'minor_name_one' => 'Paisa', 'number_system' => 'indian'],
            'AED' => ['symbol' => 'AED', 'decimals' => 2, 'position' => 'before', 'thousands' => ',', 'decimal_point' => '.', 'space' => true, 'name' => 'Dirhams', 'name_one' => 'Dirham', 'minor_name' => 'Fils', 'minor_name_one' => 'Fils', 'number_system' => 'international'],
            'JPY' => ['symbol' => '¥', 'decimals' => 0, 'position' => 'before', 'thousands' => ',', 'decimal_point' => '.', 'space' => false, 'name' => 'Yen', 'name_one' => 'Yen', 'minor_name' => null, 'number_system' => 'international'],
        ],
    ],

    'formats' => [
        'date' => 'Y-m-d',          // any PHP date() format
        'quantity_decimals' => 2,   // max decimals shown for quantities (trailing zeros trimmed)
        'timezone' => null,         // null = application timezone
        'locale' => null,           // null = application locale (used for labels)
    ],

    /**
     * Serial numbers. Final number = `format` with these tokens replaced:
     *   {prefix} {series} {delimiter} {sequence} {year} {month} {day}
     */
    'serial' => [
        'generator' => DefaultSerialNumberGenerator::class,
        'format' => '{prefix}{series}{delimiter}{sequence}',
        'prefix' => '',
        'series' => 'INV',
        'delimiter' => '-',
        'sequence_start' => 1,
        'sequence_padding' => 5,
        'reset' => 'never',         // never | yearly | monthly (counter restarts per period)

        /**
         * Where the counter lives. `database` (default) is the only built-in store that
         * cannot silently lose its value: a cache flush would restart numbering and
         * produce duplicate invoice numbers. Use `cache` only if you accept that risk,
         * `array` for tests. A custom store: add an entry with a `class` implementing
         * Contracts\SequenceStore.
         */
        'store' => env('HASHTAGCMS_INVOICE_SEQUENCE_STORE', 'database'),
        'stores' => [
            'database' => [],
            'cache' => ['store' => null, 'prefix' => 'hashtagcms-invoice:seq:'],
            'array' => [],
        ],
    ],

    'calculation' => [
        'tax_mode' => 'exclusive',          // exclusive: prices exclude tax | inclusive: prices include tax
        'tax_order' => 'after_discount',    // after_discount | before_discount (exclusive mode only)
        'compound_taxes' => false,          // default for taxes that do not say; compound = taxed on base + earlier taxes
        'rounding' => [
            'mode' => 'half_up',            // half_up | half_down | half_even | up | down
            'scope' => 'line',              // line: round every line | total: round once at the end
        ],
        'allow_negative_totals' => false,
    ],

    /**
     * Text shown by templates. Defaults live in resources/lang (translatable);
     * anything set here wins. Example: ['title' => 'Tax Invoice'].
     */
    'labels' => [],

    /**
     * Automatic taxes. `rule` names an entry of `rules` (or null for none); it is applied to every line that has no
     * taxes of its own, so explicit ->tax() on an item always wins. The `gst` profile switches the `gst` rule on.
     */
    'tax' => [
        'rule' => null,
        'rules' => [
            'gst' => [
                'resolver' => GstTaxResolver::class,
                'default_rate' => 18,       // percent; used when an item has no gst_rate and its HSN is not listed. null = require one.
                'rates' => [],              // HSN prefix => rate, e.g. ['8517' => 18, '85' => 18, '0402' => 5]; longest prefix wins
                'labels' => ['igst' => 'IGST', 'cgst' => 'CGST', 'sgst' => 'SGST'],
            ],
        ],
    ],

    'pdf' => [
        'driver' => env('HASHTAGCMS_INVOICE_PDF_DRIVER', 'dompdf'),
        'drivers' => [
            'dompdf' => [
                'class' => DompdfDriver::class,
                'options' => [
                    'isRemoteEnabled' => false,
                    'isHtml5ParserEnabled' => true,
                ],
            ],
            // Returns the rendered HTML instead of a PDF. Useful for previews and tests.
            'html' => [
                'class' => HtmlDriver::class,
                'options' => [],
            ],
        ],
        'paper' => 'a4',            // dompdf paper name, or [0, 0, width_pt, height_pt]
        'orientation' => 'portrait',
        'margins' => ['top' => '12mm', 'right' => '12mm', 'bottom' => '12mm', 'left' => '12mm'],
        // Must contain the glyphs of your currency symbols and text. dompdf's built-in Helvetica has no
        // rupee sign (prints "?"), so the default is DejaVu Sans, bundled with dompdf (covers ₹ € £ ¥ and
        // most Latin/Cyrillic/Greek). For CJK or Arabic install a font with dompdf and name it here.
        'font' => 'DejaVu Sans',
        // Tokens: {serial} {series} {sequence} {year} {month} {day} {ext}
        'filename' => '{serial}.{ext}',
    ],

    'template' => [
        'default' => 'default',
        'resolver' => ConfigTemplateResolver::class,
        'templates' => [
            'default' => 'hashtagcms-invoice::templates.default',
            'minimal' => 'hashtagcms-invoice::templates.minimal',
            'gst' => 'hashtagcms-invoice::templates.gst',
        ],
        // Look of the built-in templates.
        'options' => [
            'accent' => '#1e3a8a',  // headings and rules
            'muted' => '#6b7280',
        ],
    ],

    /**
     * Where ->save() writes files. Tokens as for pdf.filename plus nothing else.
     */
    'storage' => [
        'disk' => env('HASHTAGCMS_INVOICE_DISK', 'local'),
        'path' => 'invoices/{year}/{filename}',
        'visibility' => null,       // null = disk default | public | private
    ],

    /**
     * Keep a record of every finalised invoice (needed by the admin listing).
     * auto_persist: pdf()/stream()/download()/save() record the invoice once.
     */
    'persistence' => [
        'enabled' => env('HASHTAGCMS_INVOICE_PERSIST', true),
        'auto_persist' => true,
        'repository' => EloquentInvoiceRepository::class,
    ],

    /**
     * Per-site settings saved from the admin (stored in the invoice_settings table
     * and layered over this file). `none` disables database overrides entirely.
     */
    'settings' => [
        'store' => env('HASHTAGCMS_INVOICE_SETTINGS_STORE', 'database'),   // database | none
        'editable' => [
            'seller.name', 'seller.address', 'seller.email', 'seller.phone', 'seller.tax_id',
            'seller.bank', 'seller.upi', 'seller.signatory', 'seller.state_code',
            'tax.rule', 'tax.rules.gst.default_rate', 'tax.rules.gst.rates',
            'currency.default',
            'formats.date', 'formats.quantity_decimals',
            'serial.prefix', 'serial.series', 'serial.delimiter', 'serial.format',
            'serial.sequence_padding', 'serial.reset',
            'calculation.tax_mode', 'calculation.tax_order', 'calculation.compound_taxes',
            'calculation.rounding.mode', 'calculation.rounding.scope',
            'defaults.due_days', 'defaults.notes', 'defaults.terms', 'defaults.footer', 'defaults.copy_label',
            'pdf.paper', 'pdf.orientation', 'pdf.font', 'pdf.filename',
            'template.default',
        ],
    ],

    'events' => true,

    /**
     * HashtagCMS admin module (Invoices menu). Registered only when the HashtagCMS core
     * package is installed. Set `enabled` to false to turn it off.
     */
    'admin' => [
        'enabled' => env('HASHTAGCMS_INVOICE_ADMIN', true),
        'middleware' => ['web', 'auth:sanctum', 'cmsModuleInfo', 'cmsInterceptor'],
        // null = {hashtagcmsadmin.cmsInfo.base_path}/invoices
        'route_prefix' => env('HASHTAGCMS_INVOICE_ROUTE_PREFIX', null),
        'view_prefix' => 'hashtagcms-invoice::be.invoice',
    ],

    /**
     * Named override sets: Invoices::make('quotation'). Any key above can be overridden.
     */
    'profiles' => [
        'invoice' => [],
        'quotation' => [
            'serial' => ['series' => 'QTN'],
            'labels' => ['title' => 'Quotation'],
        ],
        // Indian GST tax invoice: INR, GST labels, copy label. Set seller.bank / seller.upi to fill the payment block.
        'gst' => [
            'currency' => ['default' => 'INR'],
            'template' => ['default' => 'gst'],
            'tax' => ['rule' => 'gst'],
            'labels' => ['title' => 'TAX INVOICE', 'tax_id' => 'GSTIN', 'serial' => 'Invoice #'],
            'defaults' => ['copy_label' => 'ORIGINAL FOR RECIPIENT'],
        ],
        // Documents you issue when money goes the other way (see docs/05-sales-and-purchases.md).
        'debit_note' => [
            'serial' => ['series' => 'DN'],
            'labels' => ['title' => 'Debit Note'],
        ],
        'self_invoice' => [
            'serial' => ['series' => 'SI'],
            'labels' => ['title' => 'Self Invoice'],
        ],
        'credit_note' => [
            'serial' => ['series' => 'CN'],
            'labels' => ['title' => 'Credit Note'],
            'calculation' => ['allow_negative_totals' => true],
        ],
    ],
];

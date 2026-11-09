# Sales, purchases and other documents

## When you charge someone: invoice

`Invoices::make()` (or the `gst` profile for an Indian tax invoice). You are the seller.

## When you pay someone

Normally **you do not create an invoice**: the supplier issues the invoice (a *purchase bill*) to you. You keep it as the record for the expense and for input tax credit. This package does not store supplier bills; keep them in your accounting system, or in a document store.

You do create a document yourself in these cases:

| Situation | Document | Profile |
|---|---|---|
| Supplier is not registered / not allowed to invoice (India: reverse charge, GST self-invoice) | **Self invoice**: you issue it in your own series, with the supplier as seller and you as buyer | `self_invoice` |
| You return goods or the supplier under-charged you | **Debit note** | `debit_note` |
| A supplier over-charged you, or you refund a customer | **Credit note** | `credit_note` |

```php
// Self invoice: the supplier is the "seller" printed on it, you are the buyer.
Invoices::make('self_invoice')
    ->seller($supplier)          // PartyContract or array
    ->buyer($ourCompany)
    ->addItem(InvoiceItem::make('Freelance design')->unitPrice(25000)->tax(Tax::percent('IGST', 18)))
    ->save();

// Refund to a customer
Invoices::make('credit_note')->seller($ourCompany)->buyer($customer)
    ->addItem(InvoiceItem::make('Refund: order 1042')->unitPrice(-499))
    ->download();
```

Each profile has its own series (`SI`, `DN`, `CN`), so numbers never mix with sales invoices. `credit_note` allows negative totals; change that in the profile if you do not want it.

Rules differ by country (for example when a self-invoice is required). Check with your accountant; the profiles only set the numbering series and the title, and you can change both in `profiles` in the config.

## Indian GST tax invoice

![GST tax invoice](../art/sample-gst-invoice.png)

```php
Invoices::make('gst')
    ->buyer(new Buyer(name: 'Amit Agarwal', phone: '9999999999', address: [...]))
    ->shippingAddress([...])            // omit when same as billing
    ->placeOfSupply('09-UTTARPRADESH')
    ->taxMode('inclusive')              // prices entered with GST included (or leave exclusive)
    ->addItem(
        InvoiceItem::make('Samsung Galaxy F23')
            ->description("Color Aqua Green\nStorage - 128 GB")
            ->meta(['hsn' => '8517'])
            ->unitPrice(16999)
            ->tax(Tax::percent('IGST', 18))        // inter-state; use CGST 9 + SGST 9 within the state
    )
    ->save();
```

The `gst` profile sets INR, the `gst` template, the "TAX INVOICE" / "GSTIN" labels and the "ORIGINAL FOR RECIPIENT" copy label. Fill the seller block once, in the config or in **Invoice Settings** in the admin:

```php
'seller' => [
    'name' => 'Amazon', 'tax_id' => '26ADCDE3836R1ZQ', 'address' => [...], 'phone' => '...', 'email' => '...',
    'bank' => ['Bank' => 'YES BANK', 'Account #' => '66789999222445', 'IFSC' => 'YESBBIN4567', 'Branch' => 'Kodihalli'],
    'upi' => 'amazon@yesbank',            // draws the payment QR (needs bacon/bacon-qr-code)
    'signature' => 'data:image/png;base64,...',   // or an absolute file path
    'signatory' => 'Amazon',
],
```

What the template prints: seller block with GSTIN and logo, copy label, invoice number and dates, customer details with billing and shipping address, place of supply, items with HSN, rate, quantity, taxable value, tax amount (with the combined percentage) and amount, taxable amount and tax breakdown, total, total items and quantity, the total in words (Indian lakh/crore numbering for INR), amount payable, UPI QR, bank details, signature, notes, terms and footer. Any block with no data is left out. Print different copies by calling `->copyLabel('DUPLICATE FOR TRANSPORTER')`, or `->copyLabel('')` for none.

Amount in words uses `name`, `name_one`, `minor_name`, `minor_name_one` and `number_system` from the currency definition; a currency without a `name` simply shows no words line. UPI QR codes are drawn only for INR invoices.

## Automatic GST

With the `gst` profile (or `tax.rule = gst` in the config or in Invoice Settings) every line **without taxes of its own** gets its GST worked out. Taxes you add yourself with `->tax()` are never replaced.

- **Supplier state**: the first two digits of the seller's GSTIN, or `seller.state_code` when the seller has no GSTIN.
- **Place of supply**: the two digits at the start of `->placeOfSupply('09-UTTARPRADESH')`. If you do not set it, the first two digits of the buyer's GSTIN are used.
- **Same state** gives **CGST + SGST**, each half the rate (9% + 9% for 18%). **Different state** gives **IGST** at the full rate.
- **Rate of a line**, first match wins: the item's `gst_rate` (`->meta(['gst_rate' => 12])`), then the longest matching HSN prefix in `tax.rules.gst.rates`, then `tax.rules.gst.default_rate`.

```php
'tax' => ['rules' => ['gst' => [
    'default_rate' => 18,
    'rates' => ['8517' => 12, '85' => 28, '0402' => 5],   // HSN prefix => %; '8517' beats '85'
    'labels' => ['igst' => 'IGST', 'cgst' => 'CGST', 'sgst' => 'SGST'],
]]],
```

All of this can be edited per site in **Invoice Settings → Automatic GST**, and each item row on the Create Invoice form has an HSN and a GST % field. Leave the item's Tax fields empty to get automatic GST.

It works with tax-inclusive and tax-exclusive prices, discounts and every rounding mode; CGST and SGST are always equal on a line.

**It never guesses.** If the seller's state, the place of supply or a line's rate cannot be worked out, the invoice is not created and the message says what is missing; no invoice number is used up. A place of supply without a two-digit code (for example "Delhi") is also refused rather than replaced by a guess.

What it does not do: there is no built-in HSN-to-rate table (rates change, so you maintain yours), it does not apply UTGST for union territories, and zero-rated exports, SEZ supplies and reverse charge are not detected. For those, enter the taxes yourself on the line (a line with its own taxes is left alone), give it a `gst_rate` of 0, or write your own rule: implement `Contracts\TaxRule` and name it under `tax.rules`.

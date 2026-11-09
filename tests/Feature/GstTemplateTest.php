<?php

namespace HashtagCms\Invoice\Tests\Feature;

use HashtagCms\Invoice\Builder\InvoiceBuilder;
use HashtagCms\Invoice\Data\Buyer;
use HashtagCms\Invoice\Data\InvoiceItem;
use HashtagCms\Invoice\Data\Seller;
use HashtagCms\Invoice\Data\Tax;
use HashtagCms\Invoice\Facades\Invoices;
use HashtagCms\Invoice\Models\InvoiceRecord;
use HashtagCms\Invoice\Support\UpiQr;
use HashtagCms\Invoice\Tests\TestCase;

class GstTemplateTest extends TestCase
{
    private const LOGO = 'data:image/svg+xml;base64,PHN2ZyB4bWxucz0iaHR0cDovL3d3dy53My5vcmcvMjAwMC9zdmciIHdpZHRoPSIzMDAiIGhlaWdodD0iOTAiPjx0ZXh0IHg9IjAiIHk9IjYwIiBmb250LXNpemU9IjY0Ij5hbWF6b248L3RleHQ+PC9zdmc+';

    /** The tax invoice from the design reference. */
    private function sample(): InvoiceBuilder
    {
        return Invoices::make('gst')->serial('INV-1')->date('2023-06-16')->dueDate('2023-06-16')
            ->seller(new Seller(
                name: 'Amazon',
                address: ['Q-city, 2nd Floor-Block A & Block B Survey Number-109,110,111/2,', 'Nanakramguda Village Serlingamplayy Mandal, Ranga Reddy Dist.', 'Hyderabad, TELANGANA, 500032'],
                email: 'Swipe@getswipe.in', phone: '9999999999', taxId: '26ADCDE3836R1ZQ',
            ))
            ->buyer(new Buyer(name: 'Amit Agarwal', phone: '9999999999', address: ['Babuganj, Hasanganj', 'Lucknow, UTTARPRADESH, 226007']))
            ->shippingAddress(['Babuganj, Hasanganj', 'Lucknow, UTTARPRADESH, 226007'])
            ->placeOfSupply('09-UTTARPRADESH')
            ->taxMode('inclusive')
            ->logo(self::LOGO)
            ->with('seller.bank', ['Bank' => 'YES BANK', 'Account #' => '66789999222445', 'IFSC' => 'YESBBIN4567', 'Branch' => 'Kodihalli'])
            ->with('seller.upi', 'amazon@yesbank')
            ->with('seller.signature', self::LOGO)
            ->with('seller.signatory', 'Amazon')
            ->addItem(InvoiceItem::make('Samsung Galaxy F23')->description("Color Aqua Green\nStorage - 128 GB\nRam - 6 GB")->meta(['hsn' => '8517'])->unitPrice(16999)->tax(Tax::percent('IGST', 18)))
            ->addItem(InvoiceItem::make('Samsung 45 Watt Travel Adapter')->description("EP-TA845XBNGIN\nColor - Black")->meta(['hsn' => '8504'])->unitPrice(2499)->tax(Tax::percent('IGST', 18)))
            ->notes('Thank you for the Business')
            ->terms("1. Goods once sold cannot be taken back or exchanged.\n2. We are not the manufacturers, company will stand for warranty as per their terms and conditions.\n3. Interest @24% p.a. will be charged for uncleared bills beyond 15 days.\n4. Subject to local Jurisdiction.")
            ->footer('This is a digitally signed document.');
    }

    private function squish(string $html): string
    {
        $html = preg_replace('#<style.*?</style>#s', '', $html);
        $text = html_entity_decode(strip_tags(str_replace('<', ' <', $html)), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim(preg_replace('/[\s\x{00A0}]+/u', ' ', $text));
    }

    public function test_the_figures_match_the_reference_invoice(): void
    {
        $totals = $this->sample()->totals();

        $this->assertSame(1949800, $totals->total->amount);          // ₹19,498.00
        $this->assertSame(1652373, $totals->net->amount);            // taxable amount ₹16,523.73
        $this->assertSame(297427, $totals->taxTotal->amount);        // IGST 18% ₹2,974.27
        $this->assertSame([1440593, 211780], array_map(fn ($l) => $l->net->amount, $totals->lines));
        $this->assertSame([259307, 38120], array_map(fn ($l) => $l->taxTotal->amount, $totals->lines));
        $this->assertSame([1699900, 249900], array_map(fn ($l) => $l->total->amount, $totals->lines));
    }

    public function test_the_page_shows_every_part_of_the_design(): void
    {
        $text = $this->squish($this->sample()->html());

        foreach ([
            'TAX INVOICE', 'ORIGINAL FOR RECIPIENT', 'Amazon', 'GSTIN 26ADCDE3836R1ZQ', 'Hyderabad, TELANGANA, 500032',
            'Phone 9999999999', 'Email Swipe@getswipe.in',
            'Invoice #: INV-1', 'Date: 2023-06-16', 'Due date: 2023-06-16',
            'Customer Details:', 'Amit Agarwal', 'Billing address:', 'Shipping address:', 'Place of Supply: 09-UTTARPRADESH',
            'Rate/Item', 'Taxable Value', 'Tax Amount',
            'Samsung Galaxy F23', 'HSN: 8517', 'Color Aqua Green', 'Storage - 128 GB', 'Ram - 6 GB', 'HSN: 8504',
            '₹14,405.93', '₹2,593.07 (18%)', '₹16,999.00', '₹2,117.80', '₹381.20 (18%)', '₹2,499.00',
            'Taxable Amount ₹16,523.73', 'IGST 18.0% ₹2,974.27', 'Total ₹19,498.00',
            'Total Items / Qty : 2 / 2',
            'Total amount (in words): INR Nineteen Thousand, Four Hundred And Ninety-Eight Rupees Only.',
            'Amount Payable: ₹19,498.00',
            'Pay using UPI:', 'amazon@yesbank', 'Bank Details:', 'YES BANK', '66789999222445', 'YESBBIN4567', 'Kodihalli',
            'For Amazon', 'Authorized Signatory',
            'Notes:', 'Thank you for the Business', 'Terms:', 'Goods once sold cannot be taken back', 'Subject to local Jurisdiction.',
            'This is a digitally signed document.',
        ] as $expected) {
            $this->assertStringContainsString($expected, $text, "missing: {$expected}");
        }
    }

    public function test_it_fits_one_a4_page_like_the_reference(): void
    {
        $pdf = $this->sample()->pdfDriver('dompdf')->pdf()->bytes();

        $this->assertStringStartsWith('%PDF-', $pdf);
        $this->assertSame(1, preg_match_all('#/Type\s*/Page\b#', $pdf));
        if ($out = getenv('INVOICE_SAMPLE_OUT')) {
            file_put_contents($out, $pdf);
        }
    }

    public function test_the_payment_qr_is_a_upi_link_for_the_exact_total(): void
    {
        if (! UpiQr::available()) {
            $this->markTestSkipped('bacon/bacon-qr-code is not installed.');
        }

        $invoice = $this->sample()->preview();

        $this->assertStringStartsWith('data:image/svg+xml;base64,', $invoice->qrCode());
        $this->assertStringContainsString('<svg', base64_decode(substr($invoice->qrCode(), strlen('data:image/svg+xml;base64,'))));
        $this->assertSame('amazon@yesbank', $invoice->upi());
        $this->assertSame(
            'upi://pay?pa=amazon%40yesbank&pn=Amazon&am=19498.00&cu=INR&tn=INV-1',
            UpiQr::uri('amazon@yesbank', 'Amazon', '19498.00', 'INV-1')
        );
        $this->assertStringContainsString('<img class="qr"', $this->sample()->html());
    }

    public function test_no_qr_for_other_currencies_or_without_a_upi_id(): void
    {
        $this->assertNull($this->sample()->currency('USD')->preview()->qrCode());
        $this->assertNull($this->sample()->with('seller.upi', null)->preview()->qrCode());
        $this->assertNull(UpiQr::dataUri('USD', 'a@b', 'x', '1.00', null));
        $this->assertNull(UpiQr::dataUri('INR', '', 'x', '1.00', null));
    }

    public function test_your_own_qr_image_wins_over_the_generated_one(): void
    {
        $invoice = $this->sample()->with('seller.qr', 'data:image/png;base64,AAAA')->preview();

        $this->assertSame('data:image/png;base64,AAAA', $invoice->qrCode());
    }

    public function test_a_broken_qr_never_stops_an_invoice(): void
    {
        $invoice = $this->sample()->with('seller.upi', str_repeat('x', 20000))->preview();   // too long to encode

        $this->assertNull($invoice->qrCode());
        $this->assertSame(1949800, $invoice->totals()->total->amount);
    }

    public function test_optional_blocks_disappear_when_empty(): void
    {
        $text = $this->squish(Invoices::make('gst')->serial('A-1')->date('2026-01-01')
            ->buyer(new Buyer(name: 'Plain'))
            ->addItem(InvoiceItem::make('Thing')->unitPrice(100)->tax(Tax::percent('GST', 18)))
            ->with('seller.bank', [])->with('seller.upi', null)->html());

        foreach (['Pay using UPI', 'Bank Details', 'Authorized Signatory', 'Shipping address', 'Place of Supply', 'HSN', 'Notes:', 'Terms:'] as $absent) {
            $this->assertStringNotContainsString($absent, $text, $absent);
        }
        $this->assertStringContainsString('Total ₹118.00', $text);
    }

    public function test_exclusive_prices_show_the_entered_rate(): void
    {
        $text = $this->squish(Invoices::make('gst')->serial('A-1')->date('2026-01-01')->buyer(new Buyer(name: 'X'))
            ->addItem(InvoiceItem::make('Thing')->unitPrice(100)->quantity(2)->tax(Tax::percent('CGST', 9))->tax(Tax::percent('SGST', 9)))->html());

        $this->assertStringContainsString('₹100.00', $text);                 // rate as entered
        $this->assertStringContainsString('₹200.00', $text);                 // taxable value
        $this->assertStringContainsString('₹36.00 (18%)', $text);            // 9% + 9% shown as the line's 18%
        $this->assertStringContainsString('CGST 9.0% ₹18.00', $text);
        $this->assertStringContainsString('SGST 9.0% ₹18.00', $text);
        $this->assertStringContainsString('Total ₹236.00', $text);
    }

    public function test_the_stored_snapshot_keeps_the_payment_block_and_style(): void
    {
        $builder = $this->sample();
        $builder->pdf();
        $record = InvoiceRecord::first();

        $invoice = $record->toInvoice();
        $this->assertSame(['Bank' => 'YES BANK', 'Account #' => '66789999222445', 'IFSC' => 'YESBBIN4567', 'Branch' => 'Kodihalli'], $invoice->bank());
        $this->assertSame('Amazon', $invoice->signatory());
        $this->assertSame('#1e3a8a', $invoice->style('accent'));
        $this->assertSame('09-UTTARPRADESH', $invoice->placeOfSupply());
        $this->assertSame(['Babuganj, Hasanganj', 'Lucknow, UTTARPRADESH, 226007'], $invoice->shippingAddress());
        $this->assertSame('ORIGINAL FOR RECIPIENT', $invoice->copyLabel());
        $this->assertSame($builder->preview()->toArray(), $invoice->toArray());

        $again = $this->squish(Invoices::renderRecord($record)->bytes());
        $this->assertStringContainsString('Total ₹19,498.00', $again);
        $this->assertStringContainsString('YESBBIN4567', $again);
    }

    public function test_invoices_stored_before_the_payment_block_existed_still_open(): void
    {
        $this->sample()->pdf();
        $record = InvoiceRecord::first();
        $payload = $record->payload;
        unset($payload['payment'], $payload['style']);
        $record->update(['payload' => $payload]);

        $invoice = $record->fresh()->toInvoice();

        $this->assertSame([], $invoice->bank());
        $this->assertNull($invoice->qrCode());
        $this->assertNull($invoice->style('accent'));
        $this->assertSame('#abc', $invoice->style('accent', '#abc'));
    }

    public function test_the_gst_profile_sets_inr_template_and_labels(): void
    {
        $invoice = Invoices::make('gst')->placeOfSupply('09-UTTARPRADESH')->with('seller.state_code', '09')->addItem(InvoiceItem::make('x')->unitPrice(1))->preview();

        $this->assertSame('INR', $invoice->currency()->code);
        $this->assertSame('gst', $invoice->template());
        $this->assertSame('TAX INVOICE', $invoice->label('title'));
        $this->assertSame('GSTIN', $invoice->label('tax_id'));
        $this->assertSame('ORIGINAL FOR RECIPIENT', $invoice->copyLabel());
    }

    public function test_the_copy_label_can_be_changed_or_removed(): void
    {
        $this->assertSame('DUPLICATE FOR TRANSPORTER', $this->sample()->copyLabel('DUPLICATE FOR TRANSPORTER')->preview()->copyLabel());
        $this->assertNull($this->sample()->copyLabel('')->preview()->copyLabel());                       // no label on this one
        $this->assertSame('ORIGINAL FOR RECIPIENT', $this->sample()->copyLabel('X')->copyLabel(null)->preview()->copyLabel());   // back to the default
        $this->assertNull($this->sample()->placeOfSupply('')->preview()->placeOfSupply());
        $this->assertSame([], $this->sample()->shippingAddress([])->preview()->shippingAddress());
    }
}

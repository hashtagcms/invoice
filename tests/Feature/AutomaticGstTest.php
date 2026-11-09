<?php

namespace HashtagCms\Invoice\Tests\Feature;

use HashtagCms\Invoice\Contracts\InvoiceItemContract;
use HashtagCms\Invoice\Contracts\TaxRule;
use HashtagCms\Invoice\Data\Buyer;
use HashtagCms\Invoice\Data\Discount;
use HashtagCms\Invoice\Data\InvoiceItem;
use HashtagCms\Invoice\Data\Seller;
use HashtagCms\Invoice\Data\Tax;
use HashtagCms\Invoice\Exceptions\InvalidConfigurationException;
use HashtagCms\Invoice\Exceptions\InvoiceException;
use HashtagCms\Invoice\Facades\Invoices;
use HashtagCms\Invoice\Models\InvoiceRecord;
use HashtagCms\Invoice\Settings\InvoiceSettings;
use HashtagCms\Invoice\Tests\TestCase;

class AutomaticGstTest extends TestCase
{
    private function gst(string $place = '09-UTTARPRADESH')
    {
        return Invoices::make('gst')
            ->seller(new Seller(name: 'Seller', taxId: '09ABCDE1234F1Z5'))
            ->buyer(new Buyer(name: 'Buyer'))
            ->placeOfSupply($place)
            ->date('2026-03-15');
    }

    public function test_inter_state_sale_gets_igst(): void
    {
        $t = $this->gst('29-KARNATAKA')->addItem(InvoiceItem::make('Thing')->unitPrice(1000))->totals();

        $this->assertSame(100000, $t->net->amount);
        $this->assertSame([['IGST', 18000]], array_map(fn ($x) => [$x['label'], $x['amount']->amount], $t->taxes));
        $this->assertSame(118000, $t->total->amount);
    }

    public function test_intra_state_sale_gets_cgst_and_sgst(): void
    {
        $t = $this->gst()->addItem(InvoiceItem::make('Thing')->unitPrice(1000))->totals();

        $this->assertSame([['CGST', 9.0, 9000], ['SGST', 9.0, 9000]], array_map(fn ($x) => [$x['label'], $x['rate'], $x['amount']->amount], $t->taxes));
        $this->assertSame(118000, $t->total->amount);   // same money as IGST
    }

    public function test_inclusive_prices_extract_cgst_and_sgst(): void
    {
        $t = $this->gst()->taxMode('inclusive')->addItem(InvoiceItem::make('Thing')->unitPrice(1180))->totals();

        $this->assertSame(100000, $t->net->amount);
        $this->assertSame(118000, $t->total->amount);
        $this->assertSame([9000, 9000], array_map(fn ($x) => $x['amount']->amount, $t->taxes));
    }

    public function test_the_reference_invoice_totals_with_automatic_igst(): void
    {
        $t = $this->gst('27-MAHARASHTRA')->taxMode('inclusive')
            ->addItem(InvoiceItem::make('Samsung Galaxy F23')->meta(['hsn' => '8517'])->unitPrice(16999))
            ->addItem(InvoiceItem::make('Samsung 45 Watt Travel Adapter')->meta(['hsn' => '8504'])->unitPrice(2499))
            ->totals();

        $this->assertSame(1949800, $t->total->amount);
        $this->assertSame(1652373, $t->net->amount);
        $this->assertSame(297427, $t->taxTotal->amount);
        $this->assertSame('IGST', $t->taxes[0]['label']);
    }

    public function test_each_line_can_have_its_own_rate(): void
    {
        $t = $this->gst('29-KARNATAKA')
            ->addItem(InvoiceItem::make('Milk')->unitPrice(100)->meta(['gst_rate' => 5]))
            ->addItem(InvoiceItem::make('Phone')->unitPrice(100)->meta(['gst_rate' => 18]))
            ->addItem(InvoiceItem::make('Bread')->unitPrice(100)->meta(['gst_rate' => 0]))
            ->totals();

        $this->assertSame([500, 1800, 0], array_map(fn ($l) => $l->taxTotal->amount, $t->lines));
        $this->assertSame(['IGST', 'IGST'], array_slice(array_map(fn ($x) => $x['label'], $t->taxes), 0, 2));
        $this->assertSame(32300, $t->total->amount);
    }

    public function test_the_hsn_table_in_the_settings_decides_the_rate(): void
    {
        $this->app->make(InvoiceSettings::class)->save(1, ['tax.rules.gst.rates' => ['8517' => 12, '85' => 28]]);

        $t = $this->gst('29-KARNATAKA')
            ->addItem(InvoiceItem::make('Phone')->unitPrice(100)->meta(['hsn' => '8517']))
            ->addItem(InvoiceItem::make('Other electronics')->unitPrice(100)->meta(['hsn' => '8504']))
            ->addItem(InvoiceItem::make('Service')->unitPrice(100)->meta(['hsn' => '9983']))
            ->totals();

        $this->assertSame([1200, 2800, 1800], array_map(fn ($l) => $l->taxTotal->amount, $t->lines));   // 12, 28, default 18
    }

    public function test_the_default_rate_can_be_changed_per_site(): void
    {
        $this->app->make(InvoiceSettings::class)->save(2, ['tax.rules.gst.default_rate' => 5]);

        $one = $this->gst('29-KARNATAKA')->addItem(InvoiceItem::make('x')->unitPrice(100))->totals();
        $two = $this->gst('29-KARNATAKA')->siteId(2)->addItem(InvoiceItem::make('x')->unitPrice(100))->totals();

        $this->assertSame(1800, $one->taxTotal->amount);
        $this->assertSame(500, $two->taxTotal->amount);
    }

    public function test_taxes_entered_by_hand_are_never_replaced(): void
    {
        $t = $this->gst('29-KARNATAKA')
            ->addItem(InvoiceItem::make('Manual')->unitPrice(100)->tax(Tax::percent('Special', 3)))
            ->addItem(InvoiceItem::make('Auto')->unitPrice(100))
            ->totals();

        $this->assertSame(['Special', 'IGST'], array_map(fn ($x) => $x['label'], $t->taxes));
        $this->assertSame([300, 1800], array_map(fn ($l) => $l->taxTotal->amount, $t->lines));
    }

    public function test_discounts_reduce_the_gst_base(): void
    {
        $t = $this->gst()->addItem(InvoiceItem::make('Thing')->unitPrice(1000)->discount(Discount::percent(10)))->discount(Discount::fixed(100))->totals();

        // 1000 - 100 - 100 = 800 ; 9% + 9% = 72 + 72
        $this->assertSame(80000, $t->net->amount);
        $this->assertSame([7200, 7200], array_map(fn ($x) => $x['amount']->amount, $t->taxes));
    }

    public function test_cgst_and_sgst_are_always_equal_even_when_rounding(): void
    {
        mt_srand(77);
        for ($i = 0; $i < 150; $i++) {
            $builder = $this->gst()->rounding(['half_up', 'half_even', 'up', 'down'][mt_rand(0, 3)], mt_rand(0, 1) ? 'line' : 'total');
            if (mt_rand(0, 1)) {
                $builder->taxMode('inclusive');
            }
            for ($k = 0, $n = mt_rand(1, 5); $k < $n; $k++) {
                $builder->addItem(InvoiceItem::make('i' . $k)->unitPrice(mt_rand(1, 99999) / 100)->quantity(mt_rand(1, 6))->meta(['gst_rate' => [0, 5, 12, 18, 28][mt_rand(0, 4)]]));
            }
            $t = $builder->totals();

            foreach ($t->lines as $line) {
                $amounts = array_map(fn ($x) => $x['amount']->amount, $line->taxes);
                $this->assertSame($amounts[0], $amounts[1], 'CGST equals SGST on every line');
            }
            $this->assertSame($t->net->amount + $t->taxTotal->amount + $t->shipping->amount, $t->total->amount);
        }
    }

    public function test_other_profiles_get_no_automatic_tax_but_it_can_be_switched_on(): void
    {
        $plain = Invoices::make()->addItem(InvoiceItem::make('x')->unitPrice(100))->totals();
        $this->assertSame([], $plain->taxes);

        $on = Invoices::make()->with('tax.rule', 'gst')->with('seller.state_code', '09')->placeOfSupply('09-UP')->addItem(InvoiceItem::make('x')->unitPrice(100))->totals();
        $this->assertSame(['CGST', 'SGST'], array_map(fn ($x) => $x['label'], $on->taxes));
    }

    public function test_the_site_setting_can_switch_it_on_for_every_invoice(): void
    {
        $this->app->make(InvoiceSettings::class)->save(1, ['tax.rule' => 'gst', 'seller.state_code' => '09']);

        $t = Invoices::make()->placeOfSupply('29-KARNATAKA')->addItem(InvoiceItem::make('x')->unitPrice(100))->totals();

        $this->assertSame(['IGST'], array_map(fn ($x) => $x['label'], $t->taxes));
    }

    public function test_the_state_code_setting_replaces_the_gstin(): void
    {
        $t = Invoices::make('gst')->seller(new Seller(name: 'No GSTIN'))->with('seller.state_code', '29')->placeOfSupply('29-KARNATAKA')
            ->addItem(InvoiceItem::make('x')->unitPrice(100))->totals();

        $this->assertSame(['CGST', 'SGST'], array_map(fn ($x) => $x['label'], $t->taxes));
    }

    public function test_a_missing_place_of_supply_stops_the_invoice_without_using_a_number(): void
    {
        $builder = Invoices::make('gst')->seller(new Seller(name: 'S', taxId: '09ABCDE1234F1Z5'))->addItem(InvoiceItem::make('x')->unitPrice(100));

        try {
            $builder->pdf();
            $this->fail('Expected the missing place of supply to be reported');
        } catch (InvoiceException $e) {
            $this->assertStringContainsString('place of supply', $e->getMessage());
        }

        $this->assertFalse($builder->isFinal());
        $this->assertSame(0, InvoiceRecord::count());
        $this->assertSame('INV-00001', (string) $this->gst()->addItem(InvoiceItem::make('x')->unitPrice(1))->preview()->serial());
    }

    public function test_an_item_that_is_not_ours_to_change_is_wrapped_not_modified(): void
    {
        $item = InvoiceItem::make('Original')->unitPrice(100);
        $this->gst('29-KARNATAKA')->addItem($item)->pdf();

        $this->assertSame([], $item->getTaxes());           // the caller's object is untouched
    }

    public function test_items_may_be_any_contract_implementation(): void
    {
        $line = new class () implements InvoiceItemContract {
            public function getTitle(): string { return 'Model line'; }
            public function getDescription(): ?string { return null; }
            public function getUnitPrice(): float|int|string { return '100'; }
            public function getQuantity(): float|int|string { return 2; }
            public function getUnit(): ?string { return null; }
            public function getDiscount(): ?\HashtagCms\Invoice\Contracts\DiscountContract { return null; }
            public function getTaxes(): array { return []; }
            public function getMeta(): array { return ['hsn' => '8517', 'gst_rate' => 12]; }
        };

        $t = $this->gst('29-KARNATAKA')->addItem($line)->totals();

        $this->assertSame(2400, $t->taxTotal->amount);
    }

    public function test_the_issued_invoice_keeps_its_gst_lines_and_prints_them(): void
    {
        $builder = $this->gst()->addItem(InvoiceItem::make('Phone')->unitPrice(1000)->meta(['hsn' => '8517']));
        $builder->pdf();

        $invoice = InvoiceRecord::first()->toInvoice();
        $this->assertSame(['CGST', 'SGST'], array_map(fn ($x) => $x['label'], $invoice->totals()->taxes));

        $text = trim(preg_replace('/\s+/', ' ', strip_tags(str_replace('<', ' <', Invoices::renderRecord(InvoiceRecord::first())->bytes()))));
        $this->assertStringContainsString('CGST 9.0%', $text);
        $this->assertStringContainsString('SGST 9.0%', $text);
        $this->assertStringContainsString('₹180.00 (18%)', $text);
        $this->assertStringContainsString('HSN: 8517', $text);
    }

    public function test_an_unknown_rule_name_is_reported(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage("'vat'");
        Invoices::make()->with('tax.rule', 'vat')->addItem(InvoiceItem::make('x')->unitPrice(1))->totals();
    }

    public function test_a_resolver_must_implement_the_contract(): void
    {
        $this->reconfigure(['tax' => ['rule' => 'bad', 'rules' => ['bad' => ['resolver' => \stdClass::class]]]]);

        $this->expectException(InvalidConfigurationException::class);
        Invoices::make()->addItem(InvoiceItem::make('x')->unitPrice(1))->totals();
    }

    public function test_your_own_rule_can_be_plugged_in(): void
    {
        $this->reconfigure(['tax' => ['rule' => 'flat', 'rules' => ['flat' => ['resolver' => FlatTenPercent::class]]]]);

        $t = Invoices::make()->addItem(InvoiceItem::make('x')->unitPrice(100))->totals();

        $this->assertSame(11000, $t->total->amount);
        $this->assertSame('Flat', $t->taxes[0]['label']);
    }
}

class FlatTenPercent implements TaxRule
{
    public function taxesFor(InvoiceItemContract $item, array $context, array $settings): array
    {
        return [Tax::percent('Flat', 10)];
    }
}

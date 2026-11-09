<?php

namespace HashtagCms\Invoice\Tests\Feature;

use Carbon\CarbonImmutable;
use HashtagCms\Invoice\Data\Buyer;
use HashtagCms\Invoice\Data\Discount;
use HashtagCms\Invoice\Data\Invoice;
use HashtagCms\Invoice\Data\InvoiceItem;
use HashtagCms\Invoice\Data\Seller;
use HashtagCms\Invoice\Data\Tax;
use HashtagCms\Invoice\Exceptions\InvalidConfigurationException;
use HashtagCms\Invoice\Exceptions\InvoiceException;
use HashtagCms\Invoice\Facades\Invoices;
use HashtagCms\Invoice\Tests\TestCase;

class BuilderTest extends TestCase
{
    private function basic(?string $profile = null)
    {
        return Invoices::make($profile)
            ->buyer(new Buyer(name: 'Acme', email: 'a@acme.test'))
            ->addItem(InvoiceItem::make('Hosting')->unitPrice(19.99)->quantity(3)->tax(Tax::percent('VAT', 21)));
    }

    public function test_totals_are_available_without_a_serial(): void
    {
        $totals = $this->basic()->totals();

        $this->assertSame(7256, $totals->total->amount);
        $this->assertSame('$72.56', $totals->total->format());
    }

    public function test_preview_does_not_consume_the_serial(): void
    {
        $builder = $this->basic();

        $this->assertSame('INV-00001', (string) $builder->preview()->serial());
        $this->assertSame('INV-00001', (string) $builder->preview()->serial());
        $this->assertStringContainsString('INV-00001', $builder->html());
        $this->assertSame('INV-00001', $builder->toArray()['serial']['formatted']);

        $builder->pdf();   // finalises: INV-00001 is now issued
        $this->assertSame('INV-00002', (string) $this->basic()->preview()->serial());
    }

    public function test_finalising_issues_one_number_however_often_it_is_rendered(): void
    {
        $builder = $this->basic();

        $builder->pdf();
        $builder->pdf();
        $builder->download();

        $this->assertTrue($builder->isFinal());
        $this->assertSame('INV-00001', (string) $builder->preview()->serial());
        $this->assertSame('INV-00002', (string) $this->basic()->preview()->serial());
    }

    public function test_numbers_are_sequential_across_invoices(): void
    {
        $numbers = [];
        for ($i = 0; $i < 3; $i++) {
            $builder = $this->basic();
            $builder->pdf();
            $numbers[] = (string) $builder->preview()->serial();
        }

        $this->assertSame(['INV-00001', 'INV-00002', 'INV-00003'], $numbers);
    }

    public function test_a_finalised_invoice_cannot_be_changed(): void
    {
        $builder = $this->basic();
        $builder->pdf();

        foreach ([
            fn () => $builder->addItem(InvoiceItem::make('x')),
            fn () => $builder->buyer(new Buyer()),
            fn () => $builder->currency('EUR'),
            fn () => $builder->shipping(1),
            fn () => $builder->with('pdf.paper', 'letter'),
            fn () => $builder->notes('x'),
        ] as $change) {
            try {
                $change();
                $this->fail('Expected the finalised builder to refuse changes');
            } catch (InvoiceException $e) {
                $this->assertStringContainsString('finalised', $e->getMessage());
            }
        }
    }

    public function test_a_failure_does_not_burn_a_number(): void
    {
        $bad = Invoices::make()->addItem(InvoiceItem::make('x')->unitPrice(-5));

        try {
            $bad->pdf();
            $this->fail('A negative total must be rejected');
        } catch (InvoiceException) {
            $this->assertFalse($bad->isFinal());
        }

        $unknownTemplate = Invoices::make()->addItem(InvoiceItem::make('x')->unitPrice(5))->template('missing');
        try {
            $unknownTemplate->pdf();
            $this->fail('An unknown template must be rejected');
        } catch (InvalidConfigurationException) {
            $this->assertFalse($unknownTemplate->isFinal());
        }

        $unknownCurrency = Invoices::make()->addItem(InvoiceItem::make('x')->unitPrice(5))->currency('XXX');
        try {
            $unknownCurrency->pdf();
            $this->fail('An unknown currency must be rejected');
        } catch (InvalidConfigurationException) {
            $this->assertFalse($unknownCurrency->isFinal());
        }

        $this->assertSame('INV-00001', (string) $this->basic()->preview()->serial());
    }

    public function test_a_render_failure_keeps_the_number_for_the_retry(): void
    {
        $builder = $this->basic()->pdfDriver('nope');

        try {
            $builder->pdf();
            $this->fail('Unknown driver');
        } catch (InvalidConfigurationException) {
        }

        $this->assertTrue($builder->isFinal());
        $number = (string) $builder->preview()->serial();
        $this->assertSame('INV-00001', $number);
    }

    public function test_explicit_serial_and_sequence(): void
    {
        $explicit = $this->basic()->serial('2026/0042');
        $this->assertSame('2026/0042', (string) $explicit->preview()->serial());
        $explicit->pdf();

        $sequence = $this->basic()->sequence(77);
        $this->assertSame('INV-00077', (string) $sequence->preview()->serial());
        $sequence->pdf();

        // Neither touched the counter.
        $this->assertSame('INV-00001', (string) $this->basic()->preview()->serial());
    }

    public function test_series_and_prefix_come_from_the_settings(): void
    {
        $this->assertSame('QTN-00001', (string) $this->basic('quotation')->preview()->serial());
        $this->assertSame('ABC-00001', (string) $this->basic()->series('ABC')->preview()->serial());
        $this->assertSame('Quotation', $this->basic('quotation')->preview()->label('title'));
    }

    public function test_invalid_inputs_are_rejected_immediately(): void
    {
        foreach ([
            fn () => Invoices::make()->sequence(0),
            fn () => Invoices::make()->serial('  '),
            fn () => Invoices::make()->shipping('free'),
            fn () => Invoices::make()->dueIn(-1),
            fn () => Invoices::make('missing-profile')->totals(),
        ] as $call) {
            try {
                $call();
                $this->fail('Expected an exception');
            } catch (InvoiceException) {
                $this->assertTrue(true);
            }
        }
    }

    public function test_sites_have_separate_counters_and_settings(): void
    {
        $this->app->make(\HashtagCms\Invoice\Settings\InvoiceSettings::class)->save(2, ['serial.prefix' => 'S2-']);

        $a = $this->basic()->siteId(1);
        $a->pdf();
        $b = $this->basic()->siteId(2);
        $b->pdf();
        $c = $this->basic()->siteId(2);

        $this->assertSame('INV-00001', (string) $a->preview()->serial());
        $this->assertSame('S2-INV-00001', (string) $b->preview()->serial());
        $this->assertSame('S2-INV-00002', (string) $c->preview()->serial());
    }

    public function test_dates_and_due_dates(): void
    {
        $fixed = Invoices::make()->date('2026-03-15 10:00:00')->dueIn(14)->addItem(InvoiceItem::make('x')->unitPrice(1))->preview();

        $this->assertSame('2026-03-15', $fixed->date()->toDateString());
        $this->assertSame('2026-03-29', $fixed->dueDate()->toDateString());

        $explicit = Invoices::make()->date(new \DateTime('2026-01-31'))->dueDate('2026-02-28')->addItem(InvoiceItem::make('x')->unitPrice(1))->preview();
        $this->assertSame('2026-02-28', $explicit->dueDate()->toDateString());

        $none = Invoices::make()->addItem(InvoiceItem::make('x')->unitPrice(1))->preview();
        $this->assertNull($none->dueDate());
    }

    public function test_default_due_days_come_from_settings(): void
    {
        $this->reconfigure(['defaults' => ['due_days' => 30, 'notes' => 'N', 'terms' => 'T', 'footer' => 'F', 'status' => 'draft']]);

        $invoice = Invoices::make()->date('2026-03-01')->addItem(InvoiceItem::make('x')->unitPrice(1))->preview();

        $this->assertSame('2026-03-31', $invoice->dueDate()->toDateString());
        $this->assertSame('N', $invoice->notes());
        $this->assertSame('T', $invoice->terms());
        $this->assertSame('F', $invoice->footer());
        $this->assertSame('draft', $invoice->status());

        $override = Invoices::make()->date('2026-03-01')->dueIn(5)->notes('mine')->status('paid')->addItem(InvoiceItem::make('x')->unitPrice(1))->preview();
        $this->assertSame('2026-03-06', $override->dueDate()->toDateString());
        $this->assertSame('mine', $override->notes());
        $this->assertSame('paid', $override->status());
    }

    public function test_the_invoice_date_defaults_to_now_in_the_configured_timezone(): void
    {
        CarbonImmutable::setTestNow('2026-06-01 23:30:00 UTC');
        $this->reconfigure(['formats' => ['date' => 'Y-m-d', 'quantity_decimals' => 2, 'timezone' => 'Asia/Kolkata', 'locale' => null]]);

        $invoice = Invoices::make()->addItem(InvoiceItem::make('x')->unitPrice(1))->preview();

        $this->assertSame('2026-06-02', $invoice->date()->toDateString());
        CarbonImmutable::setTestNow();
    }

    public function test_seller_defaults_to_the_configured_seller_and_can_be_replaced(): void
    {
        $default = $this->basic()->preview();
        $this->assertSame('Seller Co', $default->seller()->name());
        $this->assertSame(['1 Seller Road', 'Sellertown'], $default->seller()->address());

        $custom = $this->basic()->seller(new Seller(name: 'Mine'))->preview();
        $this->assertSame('Mine', $custom->seller()->name());

        $fromArray = $this->basic()->seller(['name' => 'Arr', 'tax_id' => 'T'])->preview();
        $this->assertSame('T', $fromArray->seller()->taxId());
    }

    public function test_buyer_may_be_any_party_contract(): void
    {
        $customer = new class () implements \HashtagCms\Invoice\Contracts\PartyContract {
            public function name(): ?string { return 'Model Customer'; }
            public function address(): array { return ['Line']; }
            public function email(): ?string { return null; }
            public function phone(): ?string { return null; }
            public function taxId(): ?string { return 'X1'; }
            public function customFields(): array { return ['Ref' => '7']; }
        };

        $invoice = Invoices::make()->buyer($customer)->addItem(InvoiceItem::make('x')->unitPrice(1))->preview();

        $this->assertSame('Model Customer', $invoice->buyer()->name());
        $this->assertSame('Model Customer', $invoice->toArray()['buyer']['name']);
        $this->assertSame(['Ref' => '7'], $invoice->toArray()['buyer']['custom_fields']);
    }

    public function test_items_may_be_any_item_contract_or_arrays(): void
    {
        $line = new class () implements \HashtagCms\Invoice\Contracts\InvoiceItemContract {
            public function getTitle(): string { return 'Model line'; }
            public function getDescription(): ?string { return null; }
            public function getUnitPrice(): float|int|string { return '10.50'; }
            public function getQuantity(): float|int|string { return 2; }
            public function getUnit(): ?string { return null; }
            public function getDiscount(): ?\HashtagCms\Invoice\Contracts\DiscountContract { return null; }
            public function getTaxes(): array { return []; }
            public function getMeta(): array { return []; }
        };

        $totals = Invoices::make()
            ->addItem($line)
            ->addItems([['title' => 'Arr', 'unit_price' => 4, 'quantity' => 1], InvoiceItem::make('Obj')->unitPrice(1)])
            ->totals();

        $this->assertSame(2600, $totals->total->amount);
        $this->assertCount(3, $totals->lines);
    }

    public function test_invoice_level_discount_tax_and_shipping(): void
    {
        $totals = Invoices::make()
            ->addItem(InvoiceItem::make('x')->unitPrice(100))
            ->discount(Discount::percent(10))
            ->discount(['type' => 'fixed', 'value' => 5, 'label' => 'Promo'])
            ->tax(Tax::percent('VAT', 10))
            ->tax(['label' => 'Local', 'rate' => 1])
            ->shipping(5)
            ->totals();

        // 100 - 10 - 5 = 85 ; VAT 8.50 ; Local 0.85 ; shipping 5
        $this->assertSame(8500, $totals->net->amount);
        $this->assertSame(935, $totals->taxTotal->amount);
        $this->assertSame(500, $totals->shipping->amount);
        $this->assertSame(9935, $totals->total->amount);
    }

    public function test_fluent_overrides_beat_every_other_source(): void
    {
        $this->app->make(\HashtagCms\Invoice\Settings\InvoiceSettings::class)->save(1, ['calculation.tax_mode' => 'exclusive', 'currency.default' => 'GBP']);

        $builder = Invoices::make('quotation')
            ->currency('eur')
            ->taxMode('inclusive')
            ->rounding('half_even', 'total')
            ->compoundTaxes()
            ->dateFormat('d.m.Y')
            ->paper('letter', 'landscape')
            ->template('minimal')
            ->label('title', 'Offer')
            ->locale('en')
            ->addItem(InvoiceItem::make('x')->unitPrice(100));

        $settings = $builder->settings();
        $this->assertSame('EUR', $settings['currency']['default']);
        $this->assertSame('inclusive', $settings['calculation']['tax_mode']);
        $this->assertSame(['mode' => 'half_even', 'scope' => 'total'], $settings['calculation']['rounding']);
        $this->assertTrue($settings['calculation']['compound_taxes']);
        $this->assertSame('letter', $settings['pdf']['paper']);
        $this->assertSame('landscape', $settings['pdf']['orientation']);

        $invoice = $builder->preview();
        $this->assertSame('EUR', $invoice->currency()->code);
        $this->assertSame('minimal', $invoice->template());
        $this->assertSame('Offer', $invoice->label('title'));
        $this->assertSame('d.m.Y', $invoice->dateFormat());
        $this->assertTrue($invoice->taxInclusive());
    }

    public function test_with_accepts_any_dotted_key(): void
    {
        $invoice = $this->basic()->with('pdf.margins', ['top' => '30mm'])->with('pdf.font', 'Courier')->preview();

        $this->assertSame('30mm', $invoice->margins()['top']);
        $this->assertSame('12mm', $invoice->margins()['left']); // maps merge key by key
        $this->assertSame('Courier', $invoice->font());
    }

    public function test_an_incomplete_config_reports_the_missing_key(): void
    {
        // e.g. a config file published before 'formats.date' existed
        $this->reconfigure(['formats' => ['quantity_decimals' => 2, 'timezone' => null, 'locale' => null]]);

        try {
            Invoices::make()->addItem(InvoiceItem::make('x')->unitPrice(1))->preview();
            $this->fail('Expected the missing setting to be reported');
        } catch (InvalidConfigurationException $e) {
            $this->assertStringContainsString("'formats.date'", $e->getMessage());
        }
    }

    public function test_every_setting_the_package_reads_exists_in_the_shipped_config(): void
    {
        // Walks a full finalise + save with the shipped config only; any silent fallback would hide a gap.
        \Illuminate\Support\Facades\Storage::fake('local');
        $builder = Invoices::make()->addItem(InvoiceItem::make('x')->unitPrice(1));
        $builder->save();

        $this->assertTrue($builder->isFinal());
    }

    public function test_disabled_package_refuses_to_start(): void
    {
        $this->reconfigure(['enabled' => false]);

        $this->expectException(InvoiceException::class);
        Invoices::make();
    }

    public function test_static_make_helper(): void
    {
        $builder = \HashtagCms\Invoice\Builder\InvoiceBuilder::make('quotation');

        $this->assertSame('QTN-00001', (string) $builder->preview()->serial());
    }

    public function test_snapshot_round_trip_is_lossless(): void
    {
        $builder = Invoices::make()
            ->buyer(new Buyer(name: 'Zoë <b>', address: ['A', 'B'], email: 'z@x.test', taxId: 'T', customFields: ['PO' => '1']))
            ->date('2026-03-15 08:00:00')->dueIn(10)
            ->addItem(InvoiceItem::make('Hosting')->description("Line 1\nLine 2")->unitPrice(19.99)->quantity(1.5)->unit('mo')->discount(Discount::percent(10))->tax(Tax::percent('VAT', 21)))
            ->discount(Discount::fixed(2, 'Promo'))
            ->shipping(3)
            ->notes('Note')->terms('Terms')->footer('Foot')->logo('data:image/png;base64,AAAA')
            ->meta(['order_id' => 55]);

        $original = $builder->preview();
        $snapshot = json_decode(json_encode($original->toArray()), true);
        $restored = Invoice::fromArray($snapshot);

        $this->assertSame($original->toArray(), $restored->toArray());
        $this->assertSame($original->totals()->total->amount, $restored->totals()->total->amount);
        $this->assertSame('Zoë <b>', $restored->buyer()->name());
        $this->assertSame(['order_id' => 55], $restored->meta());
        $this->assertSame('data:image/png;base64,AAAA', $restored->logo());
        $this->assertCount(1, $restored->lines());
        $this->assertSame("Line 1\nLine 2", $restored->lines()[0]['item']->getDescription());
        $this->assertSame('$' . number_format($original->totals()->total->toFloat(), 2), $restored->money($restored->totals()->total));
    }

    public function test_quantity_formatting(): void
    {
        $invoice = $this->basic()->preview();

        $this->assertSame('3', $invoice->formatQuantity(3));
        $this->assertSame('1.5', $invoice->formatQuantity('1.50'));
        $this->assertSame('0.25', $invoice->formatQuantity(0.25));
        $this->assertSame('10', $invoice->formatQuantity(10.0));
        $this->assertSame('', $invoice->formatDate(null));
    }
}

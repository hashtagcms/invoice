<?php

namespace HashtagCms\Invoice\Tests\Feature;

use HashtagCms\Invoice\Data\Buyer;
use HashtagCms\Invoice\Data\Discount;
use HashtagCms\Invoice\Data\InvoiceItem;
use HashtagCms\Invoice\Data\Tax;
use HashtagCms\Invoice\Exceptions\InvalidConfigurationException;
use HashtagCms\Invoice\Facades\Invoices;
use HashtagCms\Invoice\Tests\TestCase;
use Illuminate\Support\Facades\File;

class RenderingTest extends TestCase
{
    private function full()
    {
        return Invoices::make()
            ->date('2026-03-15')->dueIn(14)
            ->buyer(new Buyer(name: 'Acme Ltd', address: ['5 Buyer Lane', 'Buytown'], email: 'buy@acme.test', phone: '123', taxId: 'GB1', customFields: ['PO' => 'PO-77']))
            ->addItem(InvoiceItem::make('Hosting')->description("Annual plan\nincl. backups")->unitPrice(19.99)->quantity(3)->unit('mo')->discount(Discount::percent(10))->tax(Tax::percent('VAT', 21)))
            ->addItem(InvoiceItem::make('Setup')->unitPrice(50)->tax(Tax::fixed('Eco fee', 1.5)))
            ->discount(Discount::fixed(5, 'Promo'))
            ->shipping(4.5)
            ->notes("Pay within 14 days.\nThanks!")->terms('Net 14')->footer('Seller Co - reg 123');
    }

    /** Collapse whitespace so assertions do not depend on template indentation. */
    private function squish(string $html): string
    {
        return trim(preg_replace('/\s+/', ' ', $html));
    }

    public function test_default_template_shows_everything(): void
    {
        $html = $this->squish($this->full()->html());

        foreach ([
            'Invoice', 'INV-00001', '2026-03-15', '2026-03-29',
            'Seller Co', '1 Seller Road', 'Acme Ltd', '5 Buyer Lane', 'buy@acme.test', 'GB1', 'PO: PO-77',
            'Hosting', 'Annual plan', 'incl. backups', 'Setup', 'VAT 21%', 'Eco fee',
            'Subtotal', 'Shipping', '$4.50', 'Total', 'Pay within 14 days.', 'Net 14', 'Seller Co - reg 123',
        ] as $expected) {
            $this->assertStringContainsString($expected, $html, "missing: {$expected}");
        }

        // Worked by hand: line 1 = 59.97 - 6.00 (10%) - 2.60 (share of the 5.00 discount) = 51.37, +21% VAT = 62.16 ;
        // line 2 = 50.00 - 2.40 + 1.50 eco fee = 49.10 ; total = 109.97 - 11.00 + 10.79 + 1.50 + 4.50.
        foreach (['$19.99', '-$6.00', '$62.16', '$49.10', '$109.97', '-$11.00', '$10.79', '$1.50', '$115.76', '3 mo'] as $figure) {
            $this->assertStringContainsString($figure, $html, "missing: {$figure}");
        }
    }

    public function test_totals_on_the_page_match_the_calculation(): void
    {
        $builder = $this->full();
        $total = $builder->totals()->total->format();

        $this->assertStringContainsString($total, $builder->html());
    }

    public function test_discount_and_tax_columns_are_hidden_when_unused(): void
    {
        $html = Invoices::make()->addItem(InvoiceItem::make('Plain')->unitPrice(10))->html();

        $this->assertStringNotContainsString('<th class="right">Discount</th>', $html);
        $this->assertStringNotContainsString('<th class="right">Tax</th>', $html);
        $this->assertStringNotContainsString('Shipping', $html);
    }

    public function test_minimal_template(): void
    {
        $html = $this->full()->template('minimal')->html();

        $this->assertStringContainsString('Invoice INV-00001', $html);
        $this->assertStringContainsString('Hosting', $html);
    }

    public function test_user_content_is_escaped(): void
    {
        $html = Invoices::make()
            ->buyer(new Buyer(name: '<script>alert(1)</script>', address: ['<img src=x onerror=1>']))
            ->addItem(InvoiceItem::make('<b>Bold</b>')->description('<i>desc</i>')->unitPrice(1))
            ->notes('<script>evil()</script>')->terms('<u>t</u>')->footer('<s>f</s>')
            ->label('title', '<h1>T</h1>')
            ->html();

        $this->assertStringNotContainsString('<script>', $html);
        $this->assertStringNotContainsString('<img src=x', $html);
        $this->assertStringNotContainsString('<b>Bold</b>', $html);
        $this->assertStringNotContainsString('<i>desc</i>', $html);
        $this->assertStringNotContainsString('<u>t</u>', $html);
        $this->assertStringNotContainsString('<h1>T</h1>', $html);
        $this->assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $html);
        $this->assertStringContainsString('&lt;script&gt;evil()&lt;/script&gt;', $html);
    }

    public function test_notes_keep_their_line_breaks(): void
    {
        $html = Invoices::make()->addItem(InvoiceItem::make('x')->unitPrice(1))->notes("a\nb")->html();

        $this->assertMatchesRegularExpression('/a<br\s*\/?>\s*b/', $html);
    }

    public function test_labels_come_from_settings_and_fluent_overrides(): void
    {
        $this->reconfigure(['labels' => ['title' => 'Tax Invoice', 'buyer' => 'Customer']]);

        $html = Invoices::make()->label('total', 'Amount due')->addItem(InvoiceItem::make('x')->unitPrice(1))->html();

        $this->assertStringContainsString('Tax Invoice', $html);
        $this->assertStringContainsString('Customer', $html);
        $this->assertStringContainsString('Amount due', $html);
        $this->assertStringNotContainsString('>Total<', $html);
    }

    public function test_currency_and_formats_follow_the_settings(): void
    {
        $html = Invoices::make()->currency('EUR')->dateFormat('d/m/Y')->date('2026-03-05')
            ->addItem(InvoiceItem::make('x')->unitPrice(1234.5))->html();

        $this->assertStringContainsString("1.234,50\u{00A0}€", $html);
        $this->assertStringContainsString('05/03/2026', $html);
    }

    public function test_inclusive_tax_rows_are_marked_as_included(): void
    {
        $html = $this->squish(Invoices::make()->taxMode('inclusive')
            ->addItem(InvoiceItem::make('x')->unitPrice(120)->tax(Tax::percent('VAT', 20)))->html());

        $this->assertStringContainsString('VAT 20% (incl.)', $html);
        $this->assertStringContainsString('$120.00', $html);
        $this->assertStringContainsString('$20.00', $html);
    }

    public function test_exclusive_tax_rows_are_not_marked(): void
    {
        $html = Invoices::make()->addItem(InvoiceItem::make('x')->unitPrice(100)->tax(Tax::percent('VAT', 20)))->html();

        $this->assertStringNotContainsString('(incl.)', $html);
    }

    public function test_logo_margins_and_font_reach_the_page(): void
    {
        $html = Invoices::make()->logo('data:image/png;base64,AAAA')->with('pdf.margins', ['top' => '31mm'])->with('pdf.font', "Co'urier")
            ->addItem(InvoiceItem::make('x')->unitPrice(1))->html();

        $this->assertStringContainsString('<img class="logo" src="data:image/png;base64,AAAA"', $html);
        $this->assertStringContainsString('margin: 31mm', $html);
        $this->assertStringContainsString("'Courier', sans-serif", $html); // the quote in the font name is stripped
    }

    public function test_unknown_template_is_a_clear_error(): void
    {
        try {
            Invoices::make()->template('nope')->html();
            $this->fail('Expected an exception');
        } catch (InvalidConfigurationException $e) {
            $this->assertStringContainsString("'nope'", $e->getMessage());
            $this->assertStringContainsString('default', $e->getMessage());
        }
    }

    public function test_a_custom_template_can_be_registered(): void
    {
        $dir = sys_get_temp_dir() . '/invoice-views-' . uniqid();
        File::ensureDirectoryExists($dir);
        File::put($dir . '/mine.blade.php', 'CUSTOM {{ $invoice->serial() }} / {{ $labels["total"] }}');
        $this->app['view']->addLocation($dir);
        $this->reconfigure(['template' => [
            'default' => 'mine',
            'resolver' => \HashtagCms\Invoice\Rendering\ConfigTemplateResolver::class,
            'options' => ['accent' => '#000000', 'muted' => '#666666'],
            'templates' => ['mine' => 'mine'],
        ]]);

        $this->assertSame('CUSTOM INV-00001 / Total', Invoices::make()->addItem(InvoiceItem::make('x')->unitPrice(1))->html());

        File::deleteDirectory($dir);
    }

    public function test_the_make_template_command_output_renders(): void
    {
        $path = resource_path('views/invoices/rendertest.blade.php');
        @unlink($path);

        try {
            $this->artisan('make:invoice-template', ['name' => 'rendertest'])->assertSuccessful();
            $this->reconfigure(['template' => [
                'default' => 'default',
                'resolver' => \HashtagCms\Invoice\Rendering\ConfigTemplateResolver::class,
            'options' => ['accent' => '#000000', 'muted' => '#666666'],
                'templates' => ['rendertest' => 'invoices.rendertest'],
            ]]);

            $html = Invoices::make()->template('rendertest')->addItem(InvoiceItem::make('Widget')->unitPrice(2)->quantity(3))->html();

            $this->assertStringContainsString('Widget', $html);
            $this->assertStringContainsString('$6.00', $html);
        } finally {
            @unlink($path);
            @rmdir(dirname($path));
        }
    }

    public function test_html_events_can_be_switched_off(): void
    {
        $this->reconfigure(['events' => false]);
        \Illuminate\Support\Facades\Event::fake();

        Invoices::make()->addItem(InvoiceItem::make('x')->unitPrice(1))->html();

        \Illuminate\Support\Facades\Event::assertNotDispatched(\HashtagCms\Invoice\Events\InvoiceRendering::class);
    }
}

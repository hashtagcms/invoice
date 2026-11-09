<?php

namespace HashtagCms\Invoice\Tests\Feature;

use HashtagCms\Invoice\Data\Buyer;
use HashtagCms\Invoice\Data\Discount;
use HashtagCms\Invoice\Data\InvoiceItem;
use HashtagCms\Invoice\Data\Tax;
use HashtagCms\Invoice\Events\InvoiceGenerated;
use HashtagCms\Invoice\Events\InvoiceRendering;
use HashtagCms\Invoice\Events\InvoiceSaved;
use HashtagCms\Invoice\Exceptions\InvoiceException;
use HashtagCms\Invoice\Facades\Invoices;
use HashtagCms\Invoice\Models\InvoiceRecord;
use HashtagCms\Invoice\Pdf\PdfResult;
use HashtagCms\Invoice\Tests\TestCase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

class OutputAndPersistenceTest extends TestCase
{
    private function builder(string $item = 'Hosting')
    {
        return Invoices::make()
            ->buyer(new Buyer(name: 'Acme', email: 'a@acme.test'))
            ->date('2026-03-15')
            ->addItem(InvoiceItem::make($item)->unitPrice(19.99)->quantity(3)->tax(Tax::percent('VAT', 21)));
    }

    // ----- PDF output ---------------------------------------------------------------------

    public function test_a_real_pdf_is_produced_with_dompdf(): void
    {
        $result = $this->builder()->pdfDriver('dompdf')->pdf();

        $this->assertInstanceOf(PdfResult::class, $result);
        $this->assertStringStartsWith('%PDF-', $result->bytes());
        $this->assertSame('INV-00001.pdf', $result->filename());
        $this->assertSame('application/pdf', $result->mimeType());
        $this->assertGreaterThan(1000, strlen($result->bytes()));
    }

    public function test_the_default_template_renders_to_pdf_with_every_feature(): void
    {
        $result = $this->builder()
            ->pdfDriver('dompdf')->paper('letter', 'landscape')->currency('EUR')
            ->discount(Discount::percent(5))->shipping(3)->notes("a\nb")->terms('t')->footer('f')
            ->logo('data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==')
            ->pdf();

        $this->assertStringStartsWith('%PDF-', $result->bytes());
    }

    public function test_currency_symbols_are_printed_not_replaced_by_question_marks(): void
    {
        foreach (['INR' => '₹', 'EUR' => '€', 'GBP' => '£', 'JPY' => '¥'] as $code => $symbol) {
            $result = $this->builder()->pdfDriver('dompdf')->currency($code)->pdf();

            $this->assertStringContainsString('DejaVuSans', $result->bytes(), $code);
            if (trim((string) shell_exec('command -v pdftotext')) !== '') {
                $file = tempnam(sys_get_temp_dir(), 'inv') . '.pdf';
                file_put_contents($file, $result->bytes());
                $text = (string) shell_exec('pdftotext -layout ' . escapeshellarg($file) . ' -');
                unlink($file);
                $this->assertStringContainsString($symbol, $text, "{$code} symbol missing in the PDF text");
                $this->assertStringNotContainsString('?', $text, $code);
            }
        }
    }

    public function test_the_font_follows_the_setting_and_can_be_overridden(): void
    {
        $this->assertSame('DejaVu Sans', $this->builder()->preview()->font());
        $this->assertStringContainsString("'DejaVu Sans', sans-serif", $this->builder()->html());
        $this->assertSame('Courier', $this->builder()->with('pdf.font', 'Courier')->preview()->font());

        $this->reconfigure(['pdf' => array_merge((array) config('hashtagcms-invoice.pdf'), ['font' => null])]);
        $this->assertNull($this->builder()->preview()->font());
    }

    public function test_stored_invoices_without_a_font_are_rendered_with_the_configured_font(): void
    {
        $this->builder()->pdf();
        $record = InvoiceRecord::first();
        $payload = $record->payload;
        $payload['pdf']['font'] = null;               // an invoice stored before the font setting existed
        $record->update(['payload' => $payload]);

        $result = Invoices::renderRecord($record->fresh());

        $this->assertStringContainsString("'DejaVu Sans', sans-serif", $result->bytes());
        $this->assertNull($record->fresh()->toInvoice()->font());   // the stored snapshot itself is untouched
    }

    public function test_unicode_text_does_not_break_the_pdf(): void
    {
        $result = $this->builder('Größe 日本語 ₹')->pdfDriver('dompdf')->currency('INR')->pdf();

        $this->assertStringStartsWith('%PDF-', $result->bytes());
    }

    public function test_stream_and_download_responses(): void
    {
        $stream = $this->builder()->pdfDriver('dompdf')->stream();
        $this->assertSame(200, $stream->getStatusCode());
        $this->assertSame('application/pdf', $stream->headers->get('Content-Type'));
        $this->assertSame('inline; filename=INV-00001.pdf', $stream->headers->get('Content-Disposition'));
        $this->assertStringStartsWith('%PDF-', $stream->getContent());

        $download = $this->builder()->pdfDriver('dompdf')->download('custom name.pdf');
        $this->assertSame('attachment; filename="custom name.pdf"', $download->headers->get('Content-Disposition'));
    }

    public function test_filename_pattern_and_sanitising(): void
    {
        $result = $this->builder()->serial('2026/INV:7')->filename('Invoice {year}-{month} {serial}.{ext}')->pdf();

        $this->assertSame('Invoice 2026-03 2026-INV-7.html', $result->filename());
    }

    public function test_non_ascii_filenames_are_sent_safely(): void
    {
        $download = $this->builder()->serial('Müller-100%')->download();

        $disposition = $download->headers->get('Content-Disposition');
        $this->assertStringContainsString('filename=Muller-100-', $disposition); // ASCII fallback, % replaced
        $this->assertStringContainsString("filename*=utf-8''M%C3%BCller-100%25.html", $disposition);
    }

    public function test_html_driver_delivers_html(): void
    {
        $result = $this->builder()->pdf();

        $this->assertStringContainsString('<!DOCTYPE html>', $result->bytes());
        $this->assertSame('INV-00001.html', $result->filename());
        $this->assertStringStartsWith('text/html', $result->mimeType());
    }

    // ----- saving to disk -------------------------------------------------------------------

    public function test_save_writes_to_the_configured_disk_and_path(): void
    {
        Storage::fake('local');

        $path = $this->builder()->save();

        $this->assertSame('invoices/2026/INV-00001.html', $path);
        Storage::disk('local')->assertExists($path);
        $this->assertStringContainsString('INV-00001', Storage::disk('local')->get($path));
    }

    public function test_save_to_another_disk_and_custom_path(): void
    {
        Storage::fake('s3like');

        $path = $this->builder()->save('s3like', 'custom/{year}/{month}/{sequence}-{filename}');

        $this->assertSame('custom/2026/03/1-INV-00001.html', $path);
        Storage::disk('s3like')->assertExists($path);
    }

    public function test_save_defaults_can_be_set_fluently(): void
    {
        Storage::fake('docs');

        $path = $this->builder()->disk('docs')->path('{series}/{filename}')->save();

        $this->assertSame('INV/INV-00001.html', $path);
        Storage::disk('docs')->assertExists($path);
    }

    public function test_a_save_path_cannot_escape_the_disk(): void
    {
        Storage::fake('local');

        $path = $this->builder()->save('local', '../../etc/{filename}');

        $this->assertSame('etc/INV-00001.html', $path);
        Storage::disk('local')->assertExists('etc/INV-00001.html');
    }

    public function test_an_empty_save_path_is_refused(): void
    {
        Storage::fake('local');

        $this->expectException(InvoiceException::class);
        $this->builder()->save('local', '../..');
    }

    public function test_save_applies_the_configured_visibility(): void
    {
        Storage::fake('local');
        $this->reconfigure(['storage' => ['disk' => 'local', 'path' => 'invoices/{filename}', 'visibility' => 'public']]);

        $path = $this->builder()->save();

        $this->assertSame('public', Storage::disk('local')->getVisibility($path));
    }

    public function test_save_twice_writes_the_same_invoice(): void
    {
        Storage::fake('local');

        $builder = $this->builder();
        $first = $builder->save();
        $second = $builder->save();

        $this->assertSame($first, $second);
        $this->assertSame(1, InvoiceRecord::count());
        $this->assertSame($first, InvoiceRecord::first()->path);
    }

    // ----- persistence ----------------------------------------------------------------------

    public function test_outputs_record_the_invoice_once(): void
    {
        $builder = $this->builder();
        $builder->pdf();
        $builder->pdf();
        $builder->stream();
        $builder->download();

        $this->assertSame(1, InvoiceRecord::count());

        $record = InvoiceRecord::first();
        $this->assertSame('INV-00001', $record->serial);
        $this->assertSame('INV', $record->series);
        $this->assertSame(1, $record->sequence);
        $this->assertSame(1, $record->site_id);
        $this->assertSame('invoice', $record->profile);
        $this->assertSame('issued', $record->status);
        $this->assertSame('Acme', $record->buyer_name);
        $this->assertSame('a@acme.test', $record->buyer_email);
        $this->assertSame('USD', $record->currency);
        $this->assertSame('2026-03-15', $record->issued_at->toDateString());
        $this->assertNull($record->due_at);
        $this->assertSame($record->getKey(), $builder->record()->getKey());
    }

    public function test_amounts_are_stored_exactly(): void
    {
        $this->builder()->pdf();
        $record = InvoiceRecord::first();

        $this->assertEquals('59.97', $record->net_amount);
        $this->assertEquals('12.59', $record->tax_amount);
        $this->assertEquals('72.56', $record->total_amount);
    }

    public function test_the_stored_snapshot_rebuilds_the_identical_invoice(): void
    {
        $builder = $this->builder()->discount(Discount::fixed(1, 'Promo'))->shipping(2)->notes('Hello');
        $builder->pdf();
        $expected = $builder->preview()->toArray();

        $record = InvoiceRecord::first();
        $rebuilt = $record->toInvoice();

        $this->assertSame($expected, $rebuilt->toArray());
        $this->assertEquals($expected, json_decode(json_encode($record->payload), true)); // JSON turns 21.0 into 21
    }

    public function test_a_stored_invoice_can_be_rendered_again_later(): void
    {
        $this->builder()->pdf();
        $record = InvoiceRecord::first();

        // Settings changed since: the snapshot still prints the original figures and labels.
        $this->reconfigure(['currency' => ['default' => 'EUR', 'definitions' => ['EUR' => ['symbol' => '€']], 'resolver' => \HashtagCms\Invoice\Support\ConfigCurrencyResolver::class]]);

        $result = Invoices::renderRecord($record);

        $this->assertStringContainsString('$72.56', $result->bytes());
        $this->assertStringContainsString('INV-00001', $result->bytes());
        $this->assertSame('INV-00001.html', $result->filename());
    }

    public function test_a_stored_invoice_whose_template_was_removed_falls_back_to_the_default(): void
    {
        $this->builder()->template('minimal')->pdf();
        $record = InvoiceRecord::first();
        $this->assertSame('minimal', $record->payload['template']);

        $this->reconfigure(['template' => [
            'default' => 'default',
            'resolver' => \HashtagCms\Invoice\Rendering\ConfigTemplateResolver::class,
            'options' => ['accent' => '#000000', 'muted' => '#666666'],
            'templates' => ['default' => 'hashtagcms-invoice::templates.default'],
        ]]);

        $this->assertStringContainsString('INV-00001', Invoices::renderRecord($record)->bytes());
    }

    public function test_render_record_can_choose_the_driver(): void
    {
        $this->builder()->pdf();

        $result = Invoices::renderRecord(InvoiceRecord::first(), null, 'dompdf');

        $this->assertStringStartsWith('%PDF-', $result->bytes());
    }

    public function test_persist_records_without_rendering(): void
    {
        $this->reconfigure(['persistence' => array_merge((array) config('hashtagcms-invoice.persistence'), ['auto_persist' => false])]);
        Event::fake();

        $builder = $this->builder();
        $record = $builder->persist();

        $this->assertSame('INV-00001', $record->serial);
        $this->assertSame($record->getKey(), $builder->persist()->getKey());
        $this->assertSame(1, InvoiceRecord::count());
        Event::assertNotDispatched(InvoiceGenerated::class);
    }

    public function test_auto_persist_can_be_turned_off(): void
    {
        $this->reconfigure(['persistence' => array_merge((array) config('hashtagcms-invoice.persistence'), ['auto_persist' => false])]);

        $builder = $this->builder();
        $builder->pdf();
        $this->assertSame(0, InvoiceRecord::count());

        $builder->persist();   // explicit call still records, with the same number
        $this->assertSame(1, InvoiceRecord::count());
        $this->assertSame('INV-00001', InvoiceRecord::first()->serial);
    }

    public function test_persistence_can_be_disabled(): void
    {
        $this->reconfigure(['persistence' => array_merge((array) config('hashtagcms-invoice.persistence'), ['enabled' => false])]);

        $builder = $this->builder();
        $builder->pdf();
        $this->assertSame(0, InvoiceRecord::count());
        $this->assertNull($builder->record());

        $this->expectException(InvoiceException::class);
        $builder->persist();
    }

    public function test_a_duplicate_serial_is_refused(): void
    {
        $this->builder()->serial('FIXED-1')->pdf();

        try {
            $this->builder()->serial('FIXED-1')->pdf();
            $this->fail('Expected a duplicate serial to be refused');
        } catch (InvoiceException $e) {
            $this->assertStringContainsString("'FIXED-1'", $e->getMessage());
        }

        $this->assertSame(1, InvoiceRecord::count());
    }

    public function test_a_deleted_invoice_keeps_its_serial_reserved(): void
    {
        $this->builder()->serial('KEEP-1')->pdf();
        InvoiceRecord::first()->delete();

        $this->expectException(InvoiceException::class);
        $this->builder()->serial('KEEP-1')->pdf();
    }

    public function test_the_same_serial_is_allowed_on_different_sites(): void
    {
        $this->builder()->serial('SHARED-1')->siteId(1)->pdf();
        $this->builder()->serial('SHARED-1')->siteId(2)->pdf();

        $this->assertSame(2, InvoiceRecord::count());
        $this->assertSame([1, 2], InvoiceRecord::orderBy('site_id')->pluck('site_id')->all());
    }

    public function test_saved_files_are_linked_to_the_record(): void
    {
        Storage::fake('local');

        $path = $this->builder()->save();
        $record = InvoiceRecord::first();

        $this->assertSame('local', $record->disk);
        $this->assertSame($path, $record->path);
    }

    public function test_a_missing_table_explains_what_to_do(): void
    {
        Schema::drop('invoices');

        $builder = $this->builder();

        try {
            $builder->pdf();
            $this->fail('Expected an exception');
        } catch (InvoiceException $e) {
            $this->assertStringContainsString('php artisan migrate', $e->getMessage());
        }
    }

    public function test_a_failed_record_does_not_prevent_a_retry_with_the_same_number(): void
    {
        Schema::drop('invoices');
        $builder = $this->builder();

        try {
            $builder->pdf();
        } catch (InvoiceException) {
        }

        (require __DIR__ . '/../../src/Database/Migrations/2026_11_09_000001_create_invoices_table.php')->up();
        $builder->pdf();   // same builder, same number, now recorded

        $this->assertSame(['INV-00001'], InvoiceRecord::pluck('serial')->all());
    }

    public function test_profile_and_due_date_are_stored(): void
    {
        $this->builder()->dueIn(7)->pdf();
        $quotation = Invoices::make('quotation')->date('2026-03-15')->addItem(InvoiceItem::make('x')->unitPrice(1));
        $quotation->pdf();

        $invoice = InvoiceRecord::where('serial', 'INV-00001')->first();
        $this->assertSame('2026-03-22', $invoice->due_at->toDateString());
        $this->assertSame('quotation', InvoiceRecord::where('serial', 'QTN-00001')->first()->profile);
    }

    // ----- events ---------------------------------------------------------------------------

    public function test_events_are_dispatched(): void
    {
        Event::fake();
        \Illuminate\Support\Facades\Storage::fake('local');

        $this->builder()->save();

        Event::assertDispatched(InvoiceRendering::class, fn ($e) => (string) $e->invoice->serial() === 'INV-00001');
        Event::assertDispatched(InvoiceGenerated::class, fn ($e) => $e->result->filename() === 'INV-00001.html');
        Event::assertDispatched(InvoiceSaved::class, fn ($e) => $e->disk === 'local' && $e->path === 'invoices/2026/INV-00001.html');
    }

    public function test_events_can_be_disabled(): void
    {
        $this->reconfigure(['events' => false]);
        Event::fake();
        Storage::fake('local');

        $this->builder()->save();

        Event::assertNotDispatched(InvoiceRendering::class);
        Event::assertNotDispatched(InvoiceGenerated::class);
        Event::assertNotDispatched(InvoiceSaved::class);
    }
}

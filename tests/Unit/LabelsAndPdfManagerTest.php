<?php

namespace HashtagCms\Invoice\Tests\Unit;

use HashtagCms\Invoice\Contracts\PdfDriverContract;
use HashtagCms\Invoice\Exceptions\InvalidConfigurationException;
use HashtagCms\Invoice\Pdf\Drivers\DompdfDriver;
use HashtagCms\Invoice\Pdf\Drivers\HtmlDriver;
use HashtagCms\Invoice\Pdf\PdfManager;
use HashtagCms\Invoice\Pdf\PdfOptions;
use HashtagCms\Invoice\Rendering\Labels;
use HashtagCms\Invoice\Tests\TestCase;

class LabelsAndPdfManagerTest extends TestCase
{
    public function test_default_labels_come_from_the_language_file(): void
    {
        $labels = $this->app->make(Labels::class)->resolve([]);

        $this->assertSame('Invoice', $labels['title']);
        $this->assertSame('Total', $labels['total']);
        foreach (Labels::KEYS as $key) {
            $this->assertArrayHasKey($key, $labels);
            $this->assertNotSame($key, $labels[$key], "label '{$key}' has no translation");
        }
    }

    public function test_settings_override_labels(): void
    {
        $labels = $this->app->make(Labels::class)->resolve(['labels' => ['title' => 'Tax Invoice', 'custom' => 'Extra', 'total' => '', 'date' => null]]);

        $this->assertSame('Tax Invoice', $labels['title']);
        $this->assertSame('Extra', $labels['custom']);
        $this->assertSame('Total', $labels['total']);   // empty overrides are ignored
        $this->assertSame('Date', $labels['date']);
    }

    public function test_labels_follow_the_locale(): void
    {
        $this->app->make('translator')->addLines(['invoice.title' => 'Rechnung', 'invoice.total' => 'Gesamt'], 'de', 'hashtagcms-invoice');

        $de = $this->app->make(Labels::class)->resolve([], 'de');
        $viaSettings = $this->app->make(Labels::class)->resolve(['formats' => ['locale' => 'de']]);

        $this->assertSame('Rechnung', $de['title']);
        $this->assertSame('Rechnung', $viaSettings['title']);
        $this->assertSame('Invoice no.', $de['serial']); // falls back to the fallback locale
    }

    public function test_manager_builds_the_configured_drivers(): void
    {
        $manager = $this->app->make(PdfManager::class);
        $settings = (array) config('hashtagcms-invoice');

        $this->assertInstanceOf(DompdfDriver::class, $manager->driver('dompdf', $settings));
        $this->assertInstanceOf(HtmlDriver::class, $manager->driver('html', $settings));
    }

    public function test_unknown_driver_lists_the_known_ones(): void
    {
        $manager = $this->app->make(PdfManager::class);

        try {
            $manager->driver('wkhtml', (array) config('hashtagcms-invoice'));
            $this->fail('Expected an exception');
        } catch (InvalidConfigurationException $e) {
            $this->assertStringContainsString('wkhtml', $e->getMessage());
            $this->assertStringContainsString('dompdf', $e->getMessage());
        }
    }

    public function test_extend_registers_a_custom_driver_with_its_options(): void
    {
        $manager = $this->app->make(PdfManager::class);
        $seen = null;
        $manager->extend('custom', function (array $options) use (&$seen) {
            $seen = $options;

            return new HtmlDriver();
        });

        $settings = (array) config('hashtagcms-invoice');
        $settings['pdf']['drivers']['custom'] = ['options' => ['a' => 1]];

        $this->assertInstanceOf(HtmlDriver::class, $manager->driver('custom', $settings));
        $this->assertSame(['a' => 1], $seen);
    }

    public function test_extended_driver_works_without_any_config_entry(): void
    {
        $manager = $this->app->make(PdfManager::class);
        $manager->extend('bare', fn () => new HtmlDriver());

        $this->assertInstanceOf(HtmlDriver::class, $manager->driver('bare', (array) config('hashtagcms-invoice')));
    }

    public function test_a_driver_must_implement_the_contract(): void
    {
        $manager = $this->app->make(PdfManager::class);
        $manager->extend('bad', fn () => new \stdClass());

        $this->expectException(InvalidConfigurationException::class);
        $manager->driver('bad', (array) config('hashtagcms-invoice'));
    }

    public function test_a_configured_class_must_implement_the_contract(): void
    {
        $manager = $this->app->make(PdfManager::class);
        $settings = (array) config('hashtagcms-invoice');
        $settings['pdf']['drivers']['bad'] = ['class' => \stdClass::class];

        $this->expectException(InvalidConfigurationException::class);
        $manager->driver('bad', $settings);
    }

    public function test_html_driver_returns_the_html(): void
    {
        $driver = new HtmlDriver();

        $this->assertInstanceOf(PdfDriverContract::class, $driver);
        $this->assertSame('<p>x</p>', $driver->render('<p>x</p>', new PdfOptions('a4', 'portrait')));
        $this->assertSame('html', $driver->extension());
        $this->assertStringStartsWith('text/html', $driver->mimeType());
    }

    public function test_dompdf_driver_makes_a_pdf(): void
    {
        $driver = new DompdfDriver(['isRemoteEnabled' => false]);
        $pdf = $driver->render('<html><body><h1>Hello</h1></body></html>', new PdfOptions(paper: 'letter', orientation: 'landscape', font: 'Courier'));

        $this->assertStringStartsWith('%PDF-', $pdf);
        $this->assertSame('pdf', $driver->extension());
        $this->assertSame('application/pdf', $driver->mimeType());
    }

    public function test_dompdf_accepts_custom_paper_sizes(): void
    {
        $pdf = (new DompdfDriver())->render('<p>x</p>', new PdfOptions(paper: [0, 0, 300, 400], orientation: 'portrait'));

        $this->assertStringStartsWith('%PDF-', $pdf);
    }
}

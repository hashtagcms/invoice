<?php

namespace HashtagCms\Invoice\Tests\Feature;

use HashtagCms\Invoice\Contracts\CurrencyResolver;
use HashtagCms\Invoice\Contracts\InvoiceRepository;
use HashtagCms\Invoice\Contracts\PdfDriverContract;
use HashtagCms\Invoice\Contracts\SequenceStore;
use HashtagCms\Invoice\Contracts\SerialNumberGenerator;
use HashtagCms\Invoice\Contracts\SettingsStore;
use HashtagCms\Invoice\Contracts\TemplateResolver;
use HashtagCms\Invoice\Data\Currency;
use HashtagCms\Invoice\Data\InvoiceItem;
use HashtagCms\Invoice\Data\SerialNumber;
use HashtagCms\Invoice\Exceptions\InvalidConfigurationException;
use HashtagCms\Invoice\Facades\Invoices;
use HashtagCms\Invoice\InvoiceManager;
use HashtagCms\Invoice\Numbering\DefaultSerialNumberGenerator;
use HashtagCms\Invoice\Numbering\Stores\DatabaseSequenceStore;
use HashtagCms\Invoice\Pdf\PdfOptions;
use HashtagCms\Invoice\Persistence\EloquentInvoiceRepository;
use HashtagCms\Invoice\Rendering\ConfigTemplateResolver;
use HashtagCms\Invoice\Settings\DatabaseSettingsStore;
use HashtagCms\Invoice\Support\ConfigCurrencyResolver;
use HashtagCms\Invoice\Tests\TestCase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;

class ProviderAndConsoleTest extends TestCase
{
    public function test_services_are_bound_with_their_defaults(): void
    {
        $this->assertInstanceOf(InvoiceManager::class, $this->app->make('hashtagcms.invoice'));
        $this->assertSame($this->app->make(InvoiceManager::class), $this->app->make('hashtagcms.invoice'));
        $this->assertInstanceOf(DatabaseSequenceStore::class, $this->app->make(SequenceStore::class));
        $this->assertInstanceOf(DefaultSerialNumberGenerator::class, $this->app->make(SerialNumberGenerator::class));
        $this->assertInstanceOf(ConfigCurrencyResolver::class, $this->app->make(CurrencyResolver::class));
        $this->assertInstanceOf(ConfigTemplateResolver::class, $this->app->make(TemplateResolver::class));
        $this->assertInstanceOf(EloquentInvoiceRepository::class, $this->app->make(InvoiceRepository::class));
        $this->assertInstanceOf(DatabaseSettingsStore::class, $this->app->make(SettingsStore::class));
    }

    public function test_the_facade_reaches_the_manager(): void
    {
        $this->assertInstanceOf(\HashtagCms\Invoice\Builder\InvoiceBuilder::class, Invoices::make());
        $this->assertSame($this->app->make(InvoiceManager::class)->settings(), Invoices::settings());
    }

    public function test_the_package_ships_its_defaults_in_config(): void
    {
        $config = config('hashtagcms-invoice');

        foreach (['seller', 'currency', 'formats', 'serial', 'calculation', 'labels', 'pdf', 'template', 'storage', 'persistence', 'settings', 'admin', 'profiles'] as $key) {
            $this->assertArrayHasKey($key, $config);
        }
        $this->assertSame('database', $config['serial']['store']);
    }

    public function test_every_template_in_config_exists(): void
    {
        foreach (config('hashtagcms-invoice.template.templates') as $name => $view) {
            $this->assertTrue(view()->exists($view), "template '{$name}' -> {$view}");
        }
    }

    public function test_every_editable_setting_exists_in_config(): void
    {
        foreach (config('hashtagcms-invoice.settings.editable') as $key) {
            $this->assertTrue(\Illuminate\Support\Arr::has(config('hashtagcms-invoice'), $key), "{$key} is editable but has no default");
        }
    }

    public function test_every_configured_currency_is_valid(): void
    {
        $resolver = $this->app->make(CurrencyResolver::class);

        foreach (array_keys(config('hashtagcms-invoice.currency.definitions')) as $code) {
            $currency = $resolver->resolve($code, (array) config('hashtagcms-invoice'));
            $this->assertSame($code, $currency->code);
        }
    }

    public function test_unknown_currency_lists_the_known_ones(): void
    {
        try {
            $this->app->make(CurrencyResolver::class)->resolve('XYZ', (array) config('hashtagcms-invoice'));
            $this->fail('Expected an exception');
        } catch (InvalidConfigurationException $e) {
            $this->assertStringContainsString('USD', $e->getMessage());
        }
    }

    public function test_currency_lookup_is_case_insensitive(): void
    {
        $this->assertSame('EUR', $this->app->make(CurrencyResolver::class)->resolve(' eur ', (array) config('hashtagcms-invoice'))->code);
    }

    public function test_a_custom_serial_generator_can_replace_the_default(): void
    {
        $this->reconfigure(['serial' => array_merge((array) config('hashtagcms-invoice.serial'), ['generator' => FixedSerialGenerator::class])]);

        $this->assertSame('CUSTOM-9', (string) Invoices::make()->addItem(InvoiceItem::make('x')->unitPrice(1))->preview()->serial());
    }

    public function test_a_custom_currency_resolver_can_replace_the_default(): void
    {
        $this->reconfigure(['currency' => array_merge((array) config('hashtagcms-invoice.currency'), ['resolver' => BitcoinResolver::class])]);

        $totals = Invoices::make()->currency('BTC')->addItem(InvoiceItem::make('x')->unitPrice(0.5))->totals();

        $this->assertSame('₿0.50000000', $totals->total->format());
    }

    public function test_a_binding_that_does_not_implement_the_contract_is_rejected(): void
    {
        $this->reconfigure(['serial' => array_merge((array) config('hashtagcms-invoice.serial'), ['generator' => \stdClass::class])]);

        $this->expectException(InvalidConfigurationException::class);
        $this->app->make(SerialNumberGenerator::class);
    }

    public function test_extend_adds_a_pdf_driver(): void
    {
        Invoices::extend('upper', fn () => new UppercaseDriver());

        $result = Invoices::make()->pdfDriver('upper')->addItem(InvoiceItem::make('widget')->unitPrice(1))->pdf();

        $this->assertStringContainsString('WIDGET', $result->bytes());
        $this->assertSame('INV-00001.txt', $result->filename());
        $this->assertSame('text/plain', $result->mimeType());
    }

    // ----- console ------------------------------------------------------------------------

    public function test_install_command_publishes_the_config(): void
    {
        $target = config_path('hashtagcms-invoice.php');
        File::delete($target);

        try {
            $this->artisan('hashtagcms-invoice:install')->assertSuccessful();
            $this->assertFileExists($target);
            $this->assertSame(File::get(__DIR__ . '/../../config/hashtagcms-invoice.php'), File::get($target));
        } finally {
            File::delete($target);
        }
    }

    public function test_install_command_can_publish_views_and_labels(): void
    {
        $views = resource_path('views/vendor/hashtagcms-invoice');
        $lang = lang_path('vendor/hashtagcms-invoice');
        $config = config_path('hashtagcms-invoice.php');

        try {
            $this->artisan('hashtagcms-invoice:install', ['--views' => true, '--lang' => true, '--force' => true])->assertSuccessful();
            $this->assertFileExists($views . '/templates/default.blade.php');
            $this->assertFileExists($views . '/partials/items.blade.php');
            $this->assertFileExists($lang . '/en/invoice.php');
        } finally {
            File::deleteDirectory($views);
            File::deleteDirectory($lang);
            File::delete($config);
            @rmdir(dirname($views));
            @rmdir(dirname($lang));
        }
    }

    public function test_make_template_command(): void
    {
        $path = resource_path('views/invoices/my-modern.blade.php');
        File::delete($path);

        try {
            $this->artisan('make:invoice-template', ['name' => 'MyModern'])
                ->expectsOutputToContain("'my-modern' => 'invoices.my-modern'")
                ->assertSuccessful();
            $this->assertFileExists($path);
            $this->assertStringContainsString('$invoice->serial()', File::get($path));

            $this->artisan('make:invoice-template', ['name' => 'my-modern'])->assertFailed();   // exists
            $this->artisan('make:invoice-template', ['name' => 'my-modern', '--force' => true])->assertSuccessful();
        } finally {
            File::delete($path);
            @rmdir(dirname($path));
        }
    }

    public function test_make_template_rejects_bad_names(): void
    {
        foreach (['', '../evil', 'x/y', '-x', 'a.b', '..'] as $name) {
            $this->artisan('make:invoice-template', ['name' => $name])->assertFailed();
        }
    }

    // ----- migrations -------------------------------------------------------------------------

    public function test_migrations_create_the_tables_and_roll_back(): void
    {
        foreach (['invoices', 'invoice_sequences', 'invoice_settings'] as $table) {
            $this->assertTrue(Schema::hasTable($table), $table);
        }
        foreach (['site_id', 'serial', 'series', 'sequence', 'profile', 'status', 'buyer_name', 'buyer_email', 'currency', 'net_amount', 'tax_amount', 'total_amount', 'issued_at', 'due_at', 'payload', 'disk', 'path', 'deleted_at'] as $column) {
            $this->assertTrue(Schema::hasColumn('invoices', $column), $column);
        }

        $dir = __DIR__ . '/../../src/Database/Migrations/';
        foreach (['2026_11_09_000001_create_invoices_table.php', '2026_11_09_000002_create_invoice_sequences_table.php', '2026_11_09_000003_create_invoice_settings_table.php'] as $file) {
            $migration = require $dir . $file;
            $migration->up();        // running twice is harmless
            $migration->down();
        }

        foreach (['invoices', 'invoice_sequences', 'invoice_settings'] as $table) {
            $this->assertFalse(Schema::hasTable($table), $table);
        }
    }

    public function test_table_names_follow_the_config(): void
    {
        $this->reconfigure(['database' => ['connection' => null, 'tables' => ['invoices' => 'acme_invoices', 'sequences' => 'acme_seq', 'settings' => 'acme_settings']]]);

        foreach (['2026_11_09_000001_create_invoices_table.php', '2026_11_09_000002_create_invoice_sequences_table.php', '2026_11_09_000003_create_invoice_settings_table.php'] as $file) {
            (require __DIR__ . '/../../src/Database/Migrations/' . $file)->up();
        }

        $this->assertTrue(Schema::hasTable('acme_invoices'));
        $this->assertTrue(Schema::hasTable('acme_seq'));
        $this->assertTrue(Schema::hasTable('acme_settings'));

        $builder = Invoices::make()->addItem(InvoiceItem::make('x')->unitPrice(1));
        $builder->pdf();

        $this->assertSame(1, \Illuminate\Support\Facades\DB::table('acme_invoices')->count());
        $this->assertSame(1, \Illuminate\Support\Facades\DB::table('acme_seq')->count());
    }
}

class FixedSerialGenerator implements SerialNumberGenerator
{
    public function next(int $siteId, string $series, \DateTimeInterface $date, array $settings): SerialNumber
    {
        return $this->make($series, 9, $date, $settings);
    }

    public function peek(int $siteId, string $series, \DateTimeInterface $date, array $settings): SerialNumber
    {
        return $this->make($series, 9, $date, $settings);
    }

    public function make(string $series, int $sequence, \DateTimeInterface $date, array $settings): SerialNumber
    {
        return new SerialNumber($series, $sequence, 'CUSTOM-' . $sequence);
    }

    public function key(int $siteId, string $series, \DateTimeInterface $date, array $settings): string
    {
        return 'fixed';
    }
}

class BitcoinResolver implements CurrencyResolver
{
    public function resolve(string $code, array $settings): Currency
    {
        return new Currency($code, '₿', 8);
    }
}

class UppercaseDriver implements PdfDriverContract
{
    public function render(string $html, PdfOptions $options): string
    {
        return strtoupper($html);
    }

    public function extension(): string
    {
        return 'txt';
    }

    public function mimeType(): string
    {
        return 'text/plain';
    }
}

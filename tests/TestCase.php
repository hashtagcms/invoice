<?php

namespace HashtagCms\Invoice\Tests;

use HashtagCms\Invoice\HashtagCmsInvoiceServiceProvider;
use HashtagCms\Invoice\InvoiceManager;
use HashtagCms\Invoice\Numbering\Stores\ArraySequenceStore;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Orchestra\Testbench\TestCase as OrchestraTestCase;

abstract class TestCase extends OrchestraTestCase
{
    use RefreshDatabase;

    protected function getPackageProviders($app): array
    {
        return [
            HashtagCmsInvoiceServiceProvider::class,
        ];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('app.debug', false);
        $app['config']->set('app.key', 'base64:' . base64_encode(str_repeat('a', 32)));
        $app['config']->set('database.default', 'testing');
        $app['config']->set('database.connections.testing', [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
            'foreign_key_constraints' => true,
        ]);

        // Most tests read the HTML; PDF tests opt in to dompdf.
        $app['config']->set('hashtagcms-invoice.pdf.driver', 'html');
        $app['config']->set('hashtagcms-invoice.seller.name', 'Seller Co');
        $app['config']->set('hashtagcms-invoice.seller.address', ['1 Seller Road', 'Sellertown']);
    }

    /** Fresh builder. */
    protected function invoices(): InvoiceManager
    {
        return $this->app->make(InvoiceManager::class);
    }

    /** Use an in-memory counter (no database) for tests that do not care about the table. */
    protected function useArrayCounter(): ArraySequenceStore
    {
        $store = new ArraySequenceStore();
        $this->app->instance(\HashtagCms\Invoice\Contracts\SequenceStore::class, $store);
        $this->app->forgetInstance(\HashtagCms\Invoice\Contracts\SerialNumberGenerator::class);
        $this->app->forgetInstance(InvoiceManager::class);

        return $store;
    }

    /** Apply config then drop cached singletons that captured the old values. */
    protected function reconfigure(array $config): void
    {
        foreach ($config as $key => $value) {
            $this->app['config']->set('hashtagcms-invoice.' . $key, $value);
        }

        foreach ([
            \HashtagCms\Invoice\Contracts\SequenceStore::class,
            \HashtagCms\Invoice\Contracts\SerialNumberGenerator::class,
            \HashtagCms\Invoice\Contracts\SettingsStore::class,
            \HashtagCms\Invoice\Contracts\CurrencyResolver::class,
            \HashtagCms\Invoice\Contracts\TemplateResolver::class,
            \HashtagCms\Invoice\Contracts\InvoiceRepository::class,
            \HashtagCms\Invoice\Settings\InvoiceSettings::class,
            \HashtagCms\Invoice\Rendering\InvoiceRenderer::class,
            InvoiceManager::class,
        ] as $abstract) {
            $this->app->forgetInstance($abstract);
        }
    }
}

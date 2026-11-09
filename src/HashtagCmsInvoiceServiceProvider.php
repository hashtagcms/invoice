<?php

namespace HashtagCms\Invoice;

use HashtagCms\Invoice\Contracts\CurrencyResolver;
use HashtagCms\Invoice\Contracts\InvoiceRepository;
use HashtagCms\Invoice\Contracts\SequenceStore;
use HashtagCms\Invoice\Contracts\SerialNumberGenerator;
use HashtagCms\Invoice\Contracts\SettingsStore;
use HashtagCms\Invoice\Contracts\TemplateResolver;
use HashtagCms\Invoice\Exceptions\InvalidConfigurationException;
use HashtagCms\Invoice\Numbering\SequenceStoreFactory;
use HashtagCms\Invoice\Pdf\PdfManager;
use HashtagCms\Invoice\Rendering\InvoiceRenderer;
use HashtagCms\Invoice\Rendering\Labels;
use HashtagCms\Invoice\Settings\DatabaseSettingsStore;
use HashtagCms\Invoice\Settings\InvoiceSettings;
use HashtagCms\Invoice\Settings\NullSettingsStore;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\ServiceProvider;

class HashtagCmsInvoiceServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/../config/hashtagcms-invoice.php', 'hashtagcms-invoice');

        $this->app->singleton(SettingsStore::class, function (Application $app) {
            $store = (string) config('hashtagcms-invoice.settings.store', 'database');

            return match ($store) {
                'none' => new NullSettingsStore(),
                'database' => new DatabaseSettingsStore(
                    $app->make('db'),
                    config('hashtagcms-invoice.database.connection'),
                    (string) config('hashtagcms-invoice.database.tables.settings', 'invoice_settings'),
                ),
                default => throw InvalidConfigurationException::unknown('settings store', $store, ['database', 'none']),
            };
        });

        $this->app->singleton(InvoiceSettings::class, fn (Application $app) => new InvoiceSettings(
            $app->make('config'),
            $app->make(SettingsStore::class),
        ));

        $this->app->singleton(SequenceStore::class, fn (Application $app) => SequenceStoreFactory::make(
            $app,
            (array) config('hashtagcms-invoice', [])
        ));

        $this->bindFromConfig(SerialNumberGenerator::class, 'serial.generator');
        $this->bindFromConfig(CurrencyResolver::class, 'currency.resolver');
        $this->bindFromConfig(TemplateResolver::class, 'template.resolver');
        $this->bindFromConfig(InvoiceRepository::class, 'persistence.repository');

        $this->app->singleton(PdfManager::class, fn (Application $app) => new PdfManager($app));
        $this->app->singleton(Labels::class, fn (Application $app) => new Labels($app->make('translator')));
        $this->app->singleton(InvoiceRenderer::class);

        $this->app->singleton(InvoiceManager::class, fn (Application $app) => new InvoiceManager($app));
        $this->app->alias(InvoiceManager::class, 'hashtagcms.invoice');
    }

    public function boot(): void
    {
        $this->loadViewsFrom(__DIR__ . '/../resources/views', 'hashtagcms-invoice');
        $this->loadTranslationsFrom(__DIR__ . '/../resources/lang', 'hashtagcms-invoice');
        $this->loadMigrationsFrom(__DIR__ . '/Database/Migrations');

        // The admin module needs HashtagCMS core; without it the package is a plain library.
        if (config('hashtagcms-invoice.admin.enabled', true)
            && class_exists(\HashtagCms\Http\Controllers\Admin\BaseAdminController::class)) {
            $this->loadRoutesFrom(__DIR__ . '/../routes/web.php');
        }

        if ($this->app->runningInConsole()) {
            $this->commands([
                Console\InstallCommand::class,
                Console\MakeTemplateCommand::class,
            ]);

            $this->publishes([
                __DIR__ . '/../config/hashtagcms-invoice.php' => config_path('hashtagcms-invoice.php'),
            ], 'hashtagcms-invoice-config');

            $this->publishes([
                __DIR__ . '/../resources/views/templates' => resource_path('views/vendor/hashtagcms-invoice/templates'),
                __DIR__ . '/../resources/views/partials' => resource_path('views/vendor/hashtagcms-invoice/partials'),
            ], 'hashtagcms-invoice-views');

            $this->publishes([
                __DIR__ . '/../resources/lang' => $this->app->langPath('vendor/hashtagcms-invoice'),
            ], 'hashtagcms-invoice-lang');
        }
    }

    /**
     * Bind a contract to the class named in config (resolved lazily so config can change).
     */
    private function bindFromConfig(string $contract, string $configKey): void
    {
        $this->app->singleton($contract, function (Application $app) use ($contract, $configKey) {
            $class = config('hashtagcms-invoice.' . $configKey);
            $instance = $class ? $app->make($class) : null;

            if (! $instance instanceof $contract) {
                throw InvalidConfigurationException::invalid($configKey, 'must name a class implementing ' . $contract);
            }

            return $instance;
        });
    }
}

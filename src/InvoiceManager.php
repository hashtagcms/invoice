<?php

namespace HashtagCms\Invoice;

use Closure;
use HashtagCms\Invoice\Builder\InvoiceBuilder;
use HashtagCms\Invoice\Contracts\CurrencyResolver;
use HashtagCms\Invoice\Contracts\InvoiceRepository;
use HashtagCms\Invoice\Contracts\SerialNumberGenerator;
use HashtagCms\Invoice\Contracts\TaxRule;
use HashtagCms\Invoice\Exceptions\InvalidConfigurationException;
use HashtagCms\Invoice\Contracts\TemplateResolver;
use HashtagCms\Invoice\Data\Invoice;
use HashtagCms\Invoice\Exceptions\InvoiceException;
use HashtagCms\Invoice\Pdf\PdfManager;
use HashtagCms\Invoice\Pdf\PdfResult;
use HashtagCms\Invoice\Rendering\InvoiceRenderer;
use HashtagCms\Invoice\Rendering\Labels;
use HashtagCms\Invoice\Settings\InvoiceSettings;
use Illuminate\Contracts\Container\Container;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Database\Eloquent\Model;

/**
 * Entry point behind the `Invoices` facade; also the service locator for the builder.
 */
final class InvoiceManager
{
    public function __construct(private readonly Container $app)
    {
    }

    /**
     * Start a new invoice. `$profile` selects a named override set from config (quotation ...).
     */
    public function make(?string $profile = null): InvoiceBuilder
    {
        if (! config('hashtagcms-invoice.enabled', true)) {
            throw new InvoiceException('HashtagCMS Invoice is disabled (hashtagcms-invoice.enabled).');
        }

        return new InvoiceBuilder($this, $profile);
    }

    /**
     * Register a PDF driver:  Invoices::extend('snappy', fn (array $options, $app) => new MyDriver($options));
     * then select it with ->pdfDriver('snappy') or pdf.driver.
     */
    public function extend(string $name, Closure $factory): self
    {
        $this->pdf()->extend($name, $factory);

        return $this;
    }

    /**
     * Re-render a stored invoice record (admin download, re-send ...).
     *
     * @param array<string, mixed>|null $settings defaults to the settings of the record's site
     */
    public function renderRecord(Model $record, ?array $settings = null, ?string $driver = null): PdfResult
    {
        $invoice = Invoice::fromArray((array) $record->payload);
        $settings ??= $this->settings()->resolve($record->profile ?: null, (int) $record->site_id);

        return $this->renderer()->render($invoice, $settings, $driver);
    }

    /**
     * The automatic tax rule selected by `tax.rule`, with its settings, or null when none is selected.
     *
     * @param array<string, mixed> $settings
     * @return array{0: TaxRule, 1: array<string, mixed>}|null
     */
    public function taxRule(array $settings): ?array
    {
        $name = $settings['tax']['rule'] ?? null;
        if ($name === null || $name === '') {
            return null;
        }

        $definition = $settings['tax']['rules'][$name] ?? null;
        if (! is_array($definition) || empty($definition['resolver'])) {
            throw InvalidConfigurationException::unknown('tax rule', (string) $name, array_keys((array) ($settings['tax']['rules'] ?? [])));
        }

        $rule = $this->app->make($definition['resolver']);
        if (! $rule instanceof TaxRule) {
            throw InvalidConfigurationException::invalid("tax.rules.{$name}.resolver", 'must implement ' . TaxRule::class);
        }

        return [$rule, $definition];
    }

    public function settings(): InvoiceSettings
    {
        return $this->app->make(InvoiceSettings::class);
    }

    public function currencies(): CurrencyResolver
    {
        return $this->app->make(CurrencyResolver::class);
    }

    public function templates(): TemplateResolver
    {
        return $this->app->make(TemplateResolver::class);
    }

    public function serials(): SerialNumberGenerator
    {
        return $this->app->make(SerialNumberGenerator::class);
    }

    public function labels(): Labels
    {
        return $this->app->make(Labels::class);
    }

    public function renderer(): InvoiceRenderer
    {
        return $this->app->make(InvoiceRenderer::class);
    }

    public function pdf(): PdfManager
    {
        return $this->app->make(PdfManager::class);
    }

    public function events(): Dispatcher
    {
        return $this->app->make(Dispatcher::class);
    }

    /**
     * @param array<string, mixed> $settings
     */
    public function repository(array $settings): InvoiceRepository
    {
        $class = $settings['persistence']['repository'] ?? null;

        return $class ? $this->app->make($class) : $this->app->make(InvoiceRepository::class);
    }
}

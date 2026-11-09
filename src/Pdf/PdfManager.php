<?php

namespace HashtagCms\Invoice\Pdf;

use Closure;
use HashtagCms\Invoice\Contracts\PdfDriverContract;
use HashtagCms\Invoice\Exceptions\InvalidConfigurationException;
use Illuminate\Contracts\Container\Container;

final class PdfManager
{
    /** @var array<string, Closure> */
    private array $custom = [];

    public function __construct(private readonly Container $app)
    {
    }

    /**
     * Register a driver at runtime:  Invoices::extend('snappy', fn (array $options, $app) => new MyDriver($options))
     */
    public function extend(string $name, Closure $factory): void
    {
        $this->custom[$name] = $factory;
    }

    /**
     * @param array<string, mixed> $settings resolved settings
     */
    public function driver(string $name, array $settings): PdfDriverContract
    {
        $definition = $settings['pdf']['drivers'][$name] ?? null;
        $options = (array) ($definition['options'] ?? []);

        if (isset($this->custom[$name])) {
            $driver = ($this->custom[$name])($options, $this->app);
        } elseif (is_array($definition) && isset($definition['class'])) {
            $driver = $this->app->make($definition['class'], ['options' => $options]);
        } else {
            $known = array_unique([...array_keys((array) ($settings['pdf']['drivers'] ?? [])), ...array_keys($this->custom)]);
            throw InvalidConfigurationException::unknown('PDF driver', $name, $known);
        }

        if (! $driver instanceof PdfDriverContract) {
            throw InvalidConfigurationException::invalid("pdf.drivers.{$name}", 'must produce a ' . PdfDriverContract::class);
        }

        return $driver;
    }
}

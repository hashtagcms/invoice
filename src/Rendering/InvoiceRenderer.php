<?php

namespace HashtagCms\Invoice\Rendering;

use HashtagCms\Invoice\Contracts\TemplateResolver;
use HashtagCms\Invoice\Data\Invoice;
use HashtagCms\Invoice\Events\InvoiceRendering;
use HashtagCms\Invoice\Exceptions\InvalidConfigurationException;
use HashtagCms\Invoice\Pdf\PdfManager;
use HashtagCms\Invoice\Pdf\PdfOptions;
use HashtagCms\Invoice\Pdf\PdfResult;
use HashtagCms\Invoice\Support\Config;
use HashtagCms\Invoice\Support\Tokens;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Contracts\View\Factory as ViewFactory;

/**
 * Invoice -> HTML -> document bytes.
 */
final class InvoiceRenderer
{
    public function __construct(
        private readonly ViewFactory $views,
        private readonly TemplateResolver $templates,
        private readonly PdfManager $pdf,
        private readonly Dispatcher $events,
    ) {
    }

    /**
     * @param array<string, mixed> $settings
     */
    public function html(Invoice $invoice, array $settings): string
    {
        $invoice = $this->withDefaultFont($invoice, $settings);

        if (! empty($settings['events'])) {
            $this->events->dispatch(new InvoiceRendering($invoice));
        }

        return $this->views->make($this->viewFor($invoice, $settings), [
            'invoice' => $invoice,
            'labels' => $invoice->labels(),
        ])->render();
    }

    /**
     * @param array<string, mixed> $settings
     */
    public function render(Invoice $invoice, array $settings, ?string $driverName = null): PdfResult
    {
        $invoice = $this->withDefaultFont($invoice, $settings);
        $driver = $this->pdf->driver($driverName ?? (string) Config::need($settings, 'pdf.driver'), $settings);

        $bytes = $driver->render($this->html($invoice, $settings), new PdfOptions(
            paper: $invoice->paper(),
            orientation: $invoice->orientation(),
            margins: $invoice->margins(),
            font: $invoice->font(),
        ));

        return new PdfResult($bytes, $this->filename($invoice, $settings, $driver->extension()), $driver->mimeType());
    }

    /**
     * Invoices stored before a font was configured have none in their snapshot, which would print
     * currency symbols such as the rupee sign as "?". Use the configured font for them.
     *
     * @param array<string, mixed> $settings
     */
    private function withDefaultFont(Invoice $invoice, array $settings): Invoice
    {
        $font = Config::need($settings, 'pdf.font');
        if ($invoice->font() !== null || $font === null || $font === '') {
            return $invoice;
        }

        $snapshot = $invoice->toArray();
        $snapshot['pdf']['font'] = $font;

        return Invoice::fromArray($snapshot);
    }

    /** @param array<string, mixed> $settings */
    public function filename(Invoice $invoice, array $settings, string $extension): string
    {
        return Tokens::filename(Tokens::replace(
            (string) Config::need($settings, 'pdf.filename'),
            $this->tokens($invoice) + ['ext' => $extension]
        ));
    }

    /** @return array<string, string|int> */
    public function tokens(Invoice $invoice): array
    {
        return [
            'serial' => $invoice->serial()->formatted,
            'series' => $invoice->serial()->series,
            'sequence' => $invoice->serial()->sequence,
            'year' => $invoice->date()->format('Y'),
            'month' => $invoice->date()->format('m'),
            'day' => $invoice->date()->format('d'),
        ];
    }

    /**
     * Stored invoices may reference a template that was later removed from config;
     * fall back to the default template instead of failing to show an old invoice.
     *
     * @param array<string, mixed> $settings
     */
    private function viewFor(Invoice $invoice, array $settings): string
    {
        try {
            return $this->templates->resolve($invoice->template(), $settings);
        } catch (InvalidConfigurationException) {
            return $this->templates->resolve((string) Config::need($settings, 'template.default'), $settings);
        }
    }
}

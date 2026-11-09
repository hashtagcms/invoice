<?php

namespace HashtagCms\Invoice\Pdf\Drivers;

use HashtagCms\Invoice\Contracts\PdfDriverContract;
use HashtagCms\Invoice\Exceptions\MissingPdfDriverException;
use HashtagCms\Invoice\Pdf\PdfOptions;

/**
 * PDF through dompdf/dompdf (the library behind barryvdh/laravel-dompdf).
 * `options` are passed to Dompdf\Options::set(), e.g. isRemoteEnabled, chroot, defaultFont.
 */
final class DompdfDriver implements PdfDriverContract
{
    /** @param array<string, mixed> $options */
    public function __construct(private readonly array $options = [])
    {
    }

    public function render(string $html, PdfOptions $options): string
    {
        if (! class_exists(\Dompdf\Dompdf::class)) {
            throw MissingPdfDriverException::library('dompdf', 'dompdf/dompdf');
        }

        $dompdfOptions = new \Dompdf\Options();
        $merged = array_merge($this->options, $options->driverOptions);
        if ($options->font !== null && $options->font !== '') {
            $merged['defaultFont'] = $options->font;
        }
        foreach ($merged as $key => $value) {
            $dompdfOptions->set($key, $value);
        }

        $dompdf = new \Dompdf\Dompdf($dompdfOptions);
        $dompdf->setPaper($options->paper, $options->orientation);
        $dompdf->loadHtml($html);
        $dompdf->render();

        return (string) $dompdf->output();
    }

    public function extension(): string
    {
        return 'pdf';
    }

    public function mimeType(): string
    {
        return 'application/pdf';
    }
}

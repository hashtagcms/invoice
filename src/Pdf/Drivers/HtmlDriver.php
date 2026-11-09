<?php

namespace HashtagCms\Invoice\Pdf\Drivers;

use HashtagCms\Invoice\Contracts\PdfDriverContract;
use HashtagCms\Invoice\Pdf\PdfOptions;

/**
 * Returns the rendered HTML unchanged. Handy for previews, e-mail bodies and tests.
 */
final class HtmlDriver implements PdfDriverContract
{
    /** @param array<string, mixed> $options */
    public function __construct(private readonly array $options = [])
    {
    }

    public function render(string $html, PdfOptions $options): string
    {
        return $html;
    }

    public function extension(): string
    {
        return 'html';
    }

    public function mimeType(): string
    {
        return 'text/html; charset=UTF-8';
    }
}

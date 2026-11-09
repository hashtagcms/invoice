<?php

namespace HashtagCms\Invoice\Contracts;

use HashtagCms\Invoice\Pdf\PdfOptions;

interface PdfDriverContract
{
    /** Turn rendered invoice HTML into the final document bytes. */
    public function render(string $html, PdfOptions $options): string;

    /** File extension without the dot (pdf). */
    public function extension(): string;

    public function mimeType(): string;
}

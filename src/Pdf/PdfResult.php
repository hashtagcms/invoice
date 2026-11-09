<?php

namespace HashtagCms\Invoice\Pdf;

use HashtagCms\Invoice\Exceptions\InvoiceException;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\HeaderUtils;

/**
 * The generated document: bytes plus how to deliver them.
 */
final class PdfResult
{
    public function __construct(
        private readonly string $bytes,
        private readonly string $filename,
        private readonly string $mimeType = 'application/pdf',
    ) {
    }

    public function bytes(): string
    {
        return $this->bytes;
    }

    public function filename(): string
    {
        return $this->filename;
    }

    public function mimeType(): string
    {
        return $this->mimeType;
    }

    /** Show in the browser. */
    public function stream(?string $filename = null): Response
    {
        return $this->response(HeaderUtils::DISPOSITION_INLINE, $filename);
    }

    /** Force a download. */
    public function download(?string $filename = null): Response
    {
        return $this->response(HeaderUtils::DISPOSITION_ATTACHMENT, $filename);
    }

    /**
     * Write to a filesystem disk. Returns the path written.
     */
    public function save(string $disk, string $path, ?string $visibility = null): string
    {
        $options = $visibility !== null && $visibility !== '' ? ['visibility' => $visibility] : [];

        if (Storage::disk($disk)->put($path, $this->bytes, $options) === false) {
            throw new InvoiceException("Could not write the invoice to disk '{$disk}' at '{$path}'.");
        }

        return $path;
    }

    private function response(string $disposition, ?string $filename): Response
    {
        $filename ??= $this->filename;
        $fallback = str_replace(['%', '/', '\\'], '-', Str::ascii($filename));

        $response = new Response($this->bytes, 200, ['Content-Type' => $this->mimeType]);
        $response->headers->set('Content-Disposition', HeaderUtils::makeDisposition($disposition, $filename, $fallback));

        return $response;
    }
}

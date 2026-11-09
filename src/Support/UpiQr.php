<?php

namespace HashtagCms\Invoice\Support;

use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;

/**
 * Pay-by-UPI QR code as an SVG data URI. Needs the optional bacon/bacon-qr-code package;
 * without it nothing is drawn (the UPI id is still printed).
 */
final class UpiQr
{
    /** UPI is an INR-only scheme (NPCI spec), so a QR for another currency would be wrong. */
    private const CURRENCY = 'INR';

    public static function available(): bool
    {
        return class_exists(Writer::class) && class_exists(SvgImageBackEnd::class);
    }

    public static function uri(string $vpa, ?string $payee, ?string $amount, ?string $note): string
    {
        $query = array_filter([
            'pa' => $vpa,
            'pn' => $payee,
            'am' => $amount,
            'cu' => self::CURRENCY,
            'tn' => $note,
        ], fn ($v) => $v !== null && $v !== '');

        return 'upi://pay?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986);
    }

    /**
     * @return string|null data:image/svg+xml;base64,... or null when no QR can be made
     */
    public static function dataUri(string $currencyCode, string $vpa, ?string $payee, ?string $amount, ?string $note, int $size = 240): ?string
    {
        if ($vpa === '' || $currencyCode !== self::CURRENCY || ! self::available()) {
            return null;
        }

        $writer = new Writer(new ImageRenderer(new RendererStyle($size, 0), new SvgImageBackEnd()));

        return 'data:image/svg+xml;base64,' . base64_encode($writer->writeString(self::uri($vpa, $payee, $amount, $note)));
    }
}

<?php

namespace HashtagCms\Invoice\Support;

/**
 * URLs of the admin form assets (cache-busted by file time).
 */
final class AdminAssets
{
    public static function url(string $file): string
    {
        return route('hashtagcms.invoice.asset', [
            'file' => $file,
            'v' => @filemtime(dirname(__DIR__, 2) . '/resources/dist/' . $file) ?: null,
        ]);
    }
}

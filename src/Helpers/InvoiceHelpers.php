<?php

if (! function_exists('htcms_invoice_view')) {
    /**
     * Load a HashtagCMS Invoice admin view. Namespaces the name with the configured
     * view prefix (unless it already has `::`) and hands off to core's admin loader,
     * which provides the common.error fallback.
     */
    function htcms_invoice_view($name, $data = [], $isAjax = false)
    {
        if ($isAjax) {
            return response()->json($data, 200);
        }

        if (strpos($name, '::') === false) {
            $prefix = config('hashtagcms-invoice.admin.view_prefix', 'hashtagcms-invoice::be.invoice');
            if (! empty($prefix)) {
                $name = rtrim($prefix, '.') . '.' . ltrim($name, '.');
            }
        }

        return htcms_admin_view($name, $data);
    }
}

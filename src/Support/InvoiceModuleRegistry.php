<?php

namespace HashtagCms\Invoice\Support;

class InvoiceModuleRegistry
{
    public const PACKAGE_NAME = 'hashtagcms-invoice';

    /**
     * Admin menu modules contributed by this package. Keyed by a stable slug (never a
     * database id); parents are referenced by slug and resolved to the real auto-incremented
     * `cms_modules.id` when the migration runs. `controller_name` is the upsert key.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function definitions(): array
    {
        return [
            'group' => [
                'name' => 'Invoices',
                'controller_name' => 'invoices/home',
                'parent' => null,
                'icon' => 'fa fa-file-text-o',
                'description' => 'Generate, browse and configure invoices',
                'list_view_name' => null,
                'edit_view_name' => null,
                'position' => 70,
            ],
            'manage' => [
                'name' => 'All Invoices',
                'controller_name' => 'invoices/manage',
                'parent' => 'group',
                'icon' => 'fa fa-list',
                'description' => 'Issued invoices: view and download PDFs',
                'list_view_name' => null,
                'edit_view_name' => null,
                'position' => 71,
            ],
            'templates' => [
                'name' => 'Invoice Templates',
                'controller_name' => 'invoices/templates',
                'parent' => 'group',
                'icon' => 'fa fa-columns',
                'description' => 'Registered invoice templates and live previews',
                'list_view_name' => null,
                'edit_view_name' => null,
                'position' => 72,
            ],
            'settings' => [
                'name' => 'Invoice Settings',
                'controller_name' => 'invoices/settings',
                'parent' => 'group',
                'icon' => 'fa fa-cog',
                'description' => 'Seller, currency, numbering, tax and PDF settings per site',
                'list_view_name' => null,
                'edit_view_name' => null,
                'position' => 73,
            ],
            'sequences' => [
                'name' => 'Invoice Numbering',
                'controller_name' => 'invoices/sequences',
                'parent' => 'group',
                'icon' => 'fa fa-sort-numeric-asc',
                'description' => 'Current invoice counters per series',
                'list_view_name' => null,
                'edit_view_name' => null,
                'position' => 74,
            ],
        ];
    }
}

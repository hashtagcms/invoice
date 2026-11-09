<?php

namespace HashtagCms\Invoice\Tests\Fixtures;

use Closure;
use Illuminate\Http\Request;

/**
 * Stand-in for core's `cmsModuleInfo` middleware, which attaches the current module row.
 */
class FakeModuleInfo
{
    public function handle(Request $request, Closure $next)
    {
        $segments = explode('/', trim($request->path(), '/'));
        $module = $segments[1] ?? 'invoices';
        $controller = 'invoices/' . ($segments[2] ?? 'manage');

        $request->module_info = (object) [
            'name' => 'Invoice ' . $module,
            'controller_name' => $controller,
            'package' => 'hashtagcms-invoice',
            'list_view_name' => null,
            'edit_view_name' => null,
        ];

        return $next($request);
    }
}

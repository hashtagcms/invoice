<?php

use HashtagCms\Invoice\Http\Controllers\Admin\InvoiceController;
use HashtagCms\Invoice\Http\Controllers\Admin\InvoiceSequenceController;
use HashtagCms\Invoice\Http\Controllers\Admin\InvoiceSettingsController;
use HashtagCms\Invoice\Http\Controllers\Admin\InvoiceTemplateController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| HashtagCMS Invoice: admin (web) routes
|--------------------------------------------------------------------------
| Loaded only when HashtagCMS core is installed. Same pattern as the other
| HashtagCMS packages: {prefix}/{module}/{action}/{id}
|   admin/invoices/manage            -> InvoiceController@index
|   admin/invoices/manage/show/5     -> InvoiceController@show(5)
|   admin/invoices/manage/pdf/5      -> InvoiceController@pdf(5)
|   admin/invoices/settings          -> InvoiceSettingsController@index
*/

$adminBasePath = trim(config('hashtagcmsadmin.cmsInfo.base_path', 'admin'), '/');
$routePrefix = trim(config('hashtagcms-invoice.admin.route_prefix') ?: ($adminBasePath . '/invoices'), '/');
$middleware = config('hashtagcms-invoice.admin.middleware', ['web', 'auth:sanctum', 'cmsModuleInfo', 'cmsInterceptor']);

// Form script and stylesheet for the admin forms. Public (like the other HashtagCMS package assets) so the browser can load it
// as a <script src>; the whitelist below is the only thing it can serve.
Route::get($routePrefix . '/manage/asset/{file}', function (string $file) {
    $allowed = [
        'invoice-form.js' => 'application/javascript; charset=utf-8',
        'invoice-admin.css' => 'text/css; charset=utf-8',
    ];
    abort_unless(isset($allowed[$file]), 404);

    $path = dirname(__DIR__) . '/resources/dist/' . $file;
    abort_unless(is_file($path), 404);

    return response()->file($path, ['Content-Type' => $allowed[$file]]);
})->where('file', '[A-Za-z0-9._-]+')->name('hashtagcms.invoice.asset');

Route::prefix($routePrefix)
    ->middleware($middleware)
    ->name('hashtagcms.invoice.')
    ->group(function () use ($routePrefix) {

        Route::get('home', fn () => redirect($routePrefix . '/manage'))->name('home');

        Route::controller(InvoiceController::class)
            ->prefix('manage')
            ->name('manage.')
            ->group(function () {
                Route::match(['get', 'post'], '/', 'index')->name('index');
                Route::match(['get', 'post'], 'search', 'search')->name('search');
                Route::get('create', 'create')->name('create');
                Route::post('store', 'store')->name('store');
                Route::post('preview', 'preview')->name('preview');
                Route::get('show/{id}', 'show')->name('show');
                Route::get('pdf/{id}', 'pdf')->name('pdf');
                Route::match(['get', 'post', 'delete'], 'destroy/{id}', 'destroy')->name('destroy');
            });

        Route::controller(InvoiceTemplateController::class)
            ->prefix('templates')
            ->name('templates.')
            ->group(function () {
                Route::get('/', 'index')->name('index');
                Route::get('preview/{name}', 'preview')->name('preview');
            });

        Route::controller(InvoiceSettingsController::class)
            ->prefix('settings')
            ->name('settings.')
            ->group(function () {
                Route::get('/', 'index')->name('index');
                Route::post('store', 'store')->name('store');
            });

        Route::controller(InvoiceSequenceController::class)
            ->prefix('sequences')
            ->name('sequences.')
            ->group(function () {
                Route::get('/', 'index')->name('index');
                Route::post('reset', 'reset')->name('reset');
            });
    });

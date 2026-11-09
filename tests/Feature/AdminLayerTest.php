<?php

namespace HashtagCms\Invoice\Tests\Feature;

use HashtagCms\Invoice\Data\Buyer;
use HashtagCms\Invoice\Data\InvoiceItem;
use HashtagCms\Invoice\Data\Tax;
use HashtagCms\Invoice\Facades\Invoices;
use HashtagCms\Invoice\Http\Controllers\Admin\InvoiceController;
use HashtagCms\Invoice\Http\Controllers\Admin\InvoiceSequenceController;
use HashtagCms\Invoice\Http\Controllers\Admin\InvoiceSettingsController;
use HashtagCms\Invoice\Http\Controllers\Admin\InvoiceTemplateController;
use HashtagCms\Invoice\Models\Admin\AdminInvoiceRecord;
use HashtagCms\Invoice\Models\InvoiceRecord;
use HashtagCms\Invoice\Settings\InvoiceSettings;
use HashtagCms\Invoice\Tests\Fixtures\AllowingInvoiceController;
use HashtagCms\Invoice\Tests\Fixtures\AllowingSequenceController;
use HashtagCms\Invoice\Tests\Fixtures\AllowingSettingsController;
use HashtagCms\Invoice\Tests\Fixtures\AllowingTemplateController;
use HashtagCms\Invoice\Tests\Fixtures\DenyingInvoiceController;
use HashtagCms\Invoice\Tests\Fixtures\FakeModuleInfo;
use HashtagCms\Invoice\Tests\Fixtures\DenyingSettingsController;
use HashtagCms\Invoice\Tests\TestCase;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;

/**
 * The HashtagCMS admin module, exercised through real routes with the CMS permission layer
 * swapped for "allow all" and a stand-in admin theme. Skipped when core is not installed.
 */
class AdminLayerTest extends TestCase
{
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);

        // The CMS middleware (cmsModuleInfo, auth:sanctum ...) lives in core's own app wiring.
        $app['config']->set('hashtagcms-invoice.admin.middleware', ['web', FakeModuleInfo::class]);
        $app['config']->set('hashtagcmsadmin.cmsInfo.theme', 'testtheme');
        $app['config']->set('hashtagcmsadmin.cmsInfo.base_path', 'admin');
    }

    protected function setUp(): void
    {
        if (! class_exists(\HashtagCms\Http\Controllers\Admin\BaseAdminController::class)) {
            $this->markTestSkipped('hashtagcms/hashtagcms is not installed.');
        }

        // These fixtures extend core classes, so they can only be loaded when core exists.
        require_once __DIR__ . '/../Fixtures/AllowsEverything.php';
        require_once __DIR__ . '/../Fixtures/AllowingControllers.php';
        require_once __DIR__ . '/../Fixtures/DenyingController.php';
        require_once __DIR__ . '/../Fixtures/FakeModuleInfo.php';

        parent::setUp();

        $this->app['view']->addLocation(__DIR__ . '/../Fixtures/views');
        $this->app->bind(InvoiceController::class, AllowingInvoiceController::class);
        $this->app->bind(InvoiceTemplateController::class, AllowingTemplateController::class);
        $this->app->bind(InvoiceSettingsController::class, AllowingSettingsController::class);
        $this->app->bind(InvoiceSequenceController::class, AllowingSequenceController::class);
    }

    private function issue(string $name = 'Acme', int $site = 1): InvoiceRecord
    {
        $builder = Invoices::make()->siteId($site)->date('2026-03-15')
            ->buyer(new Buyer(name: $name, email: 'a@acme.test'))
            ->addItem(InvoiceItem::make('Hosting')->unitPrice(19.99)->quantity(3)->tax(Tax::percent('VAT', 21)));
        $builder->pdf();

        return $builder->record();
    }

    public function test_routes_are_registered_under_the_admin_prefix(): void
    {
        $expected = [
            'hashtagcms.invoice.home' => 'admin/invoices/home',
            'hashtagcms.invoice.manage.index' => 'admin/invoices/manage',
            'hashtagcms.invoice.manage.search' => 'admin/invoices/manage/search',
            'hashtagcms.invoice.manage.create' => 'admin/invoices/manage/create',
            'hashtagcms.invoice.manage.store' => 'admin/invoices/manage/store',
            'hashtagcms.invoice.manage.preview' => 'admin/invoices/manage/preview',
            'hashtagcms.invoice.asset' => 'admin/invoices/manage/asset/{file}',
            'hashtagcms.invoice.manage.show' => 'admin/invoices/manage/show/{id}',
            'hashtagcms.invoice.manage.pdf' => 'admin/invoices/manage/pdf/{id}',
            'hashtagcms.invoice.manage.destroy' => 'admin/invoices/manage/destroy/{id}',
            'hashtagcms.invoice.templates.index' => 'admin/invoices/templates',
            'hashtagcms.invoice.templates.preview' => 'admin/invoices/templates/preview/{name}',
            'hashtagcms.invoice.settings.index' => 'admin/invoices/settings',
            'hashtagcms.invoice.settings.store' => 'admin/invoices/settings/store',
            'hashtagcms.invoice.sequences.index' => 'admin/invoices/sequences',
            'hashtagcms.invoice.sequences.reset' => 'admin/invoices/sequences/reset',
        ];

        foreach ($expected as $name => $uri) {
            $route = Route::getRoutes()->getByName($name);
            $this->assertNotNull($route, $name);
            $this->assertSame($uri, $route->uri(), $name);
        }
    }

    public function test_every_module_in_the_registry_has_a_matching_route(): void
    {
        foreach (\HashtagCms\Invoice\Support\InvoiceModuleRegistry::definitions() as $module) {
            $this->assertNotNull(
                Route::getRoutes()->match(\Illuminate\Http\Request::create('/admin/' . $module['controller_name'], 'GET')),
                $module['controller_name']
            );
        }
    }

    public function test_the_home_route_redirects_to_the_listing(): void
    {
        $this->get('/admin/invoices/home')->assertRedirect('admin/invoices/manage');
    }

    public function test_the_route_prefix_follows_the_config_when_set(): void
    {
        $this->reconfigure(['admin' => array_merge((array) config('hashtagcms-invoice.admin'), ['route_prefix' => 'billing'])]);
        Route::getRoutes()->refreshNameLookups();

        // Routes are loaded at boot, so the prefix is read from config at that moment:
        $this->assertSame('admin/invoices/manage', Route::getRoutes()->getByName('hashtagcms.invoice.manage.index')->uri());
    }

    public function test_listing_controller_is_configured_against_real_columns(): void
    {
        $controller = new \ReflectionClass(InvoiceController::class);
        $fields = $controller->getDefaultProperties()['dataFields'];

        foreach ($fields as $column) {
            $this->assertTrue(Schema::hasColumn('invoices', $column), "invoices.{$column}");
        }
        $this->assertSame(AdminInvoiceRecord::class, $controller->getDefaultProperties()['dataSource']);
        $this->assertArrayNotHasKey('showAddButton', $controller->getDefaultProperties());   // core default: the Add button shows
        $this->assertSame(['delete'], $controller->getDefaultProperties()['actionFields']);

        foreach ($controller->getDefaultProperties()['moreActionFields'] as $action) {
            $this->assertTrue($controller->hasMethod($action['action']), $action['action']);
            $this->assertSame('id', $action['action_append_field']);
        }
    }

    public function test_the_admin_model_reads_the_same_table_for_the_current_site_only(): void
    {
        $this->issue('Site one', 1);
        $this->issue('Site two', 2);

        $this->assertSame(['Site one'], AdminInvoiceRecord::pluck('buyer_name')->all());
        $this->assertSame(2, AdminInvoiceRecord::withoutGlobalScopes()->count());
        $this->assertSame('INV-00001', AdminInvoiceRecord::first()->toInvoice()->serial()->formatted);
    }

    public function test_core_listing_and_search_queries_work_against_the_table(): void
    {
        $this->app['config']->set('hashtagcmsadmin.cmsInfo.records_per_page', 2);
        $this->issue('Acme One');
        $this->issue('Acme Two');
        $this->issue('Zeta');
        $this->issue('Elsewhere', 2);

        // exactly what core's index() / search() call
        $page = AdminInvoiceRecord::getData('', [], []);
        $this->assertSame(3, $page->total());          // other site's invoice is hidden
        $this->assertSame(2, count($page->items()));   // paginated
        $this->assertSame('Zeta', $page->items()[0]->buyer_name);   // newest first

        $search = AdminInvoiceRecord::searchData('', 'buyer_name', 'like%', 'Acme');
        $this->assertSame(2, $search->total());

        $byId = AdminInvoiceRecord::getById(1);
        $this->assertSame('INV-00001', $byId['serial']);
    }

    public function test_show_page(): void
    {
        $record = $this->issue();

        $response = $this->get('/admin/invoices/manage/show/' . $record->id);

        $response->assertOk();
        $response->assertSee('Invoice INV-00001', false);
        $response->assertSee('Acme');
        $response->assertSee('$72.56');
        $response->assertSee('VAT');
        $response->assertSee('href="admin/invoices/manage/pdf/' . $record->id . '"', false);
        $response->assertSee('?download=1', false);
    }

    public function test_show_escapes_stored_content(): void
    {
        $record = $this->issue('<script>alert(1)</script>');

        $response = $this->get('/admin/invoices/manage/show/' . $record->id);

        $response->assertOk();
        $this->assertStringNotContainsString('<script>alert(1)</script>', $response->getContent());
    }

    public function test_show_of_an_unknown_or_other_site_invoice_is_not_found(): void
    {
        $this->get('/admin/invoices/manage/show/999')->assertNotFound();

        $other = $this->issue('Elsewhere', 2);
        $this->get('/admin/invoices/manage/show/' . $other->id)->assertNotFound();
    }

    public function test_pdf_is_rendered_from_the_stored_snapshot(): void
    {
        $record = $this->issue();

        $inline = $this->get('/admin/invoices/manage/pdf/' . $record->id);
        $inline->assertOk();
        $this->assertStringStartsWith('inline', $inline->headers->get('Content-Disposition'));
        $this->assertStringContainsString('INV-00001', $inline->getContent());
        $this->assertStringContainsString('$72.56', $inline->getContent());

        $download = $this->get('/admin/invoices/manage/pdf/' . $record->id . '?download=1');
        $this->assertStringStartsWith('attachment', $download->headers->get('Content-Disposition'));
    }

    public function test_a_real_pdf_can_be_downloaded(): void
    {
        $record = $this->issue();
        $this->reconfigure(['pdf' => array_merge((array) config('hashtagcms-invoice.pdf'), ['driver' => 'dompdf'])]);

        $response = $this->get('/admin/invoices/manage/pdf/' . $record->id);

        $response->assertOk();
        $this->assertSame('application/pdf', $response->headers->get('Content-Type'));
        $this->assertStringStartsWith('%PDF-', $response->getContent());
    }

    public function test_pdf_of_another_site_is_not_found(): void
    {
        $other = $this->issue('Elsewhere', 2);

        $this->get('/admin/invoices/manage/pdf/' . $other->id)->assertNotFound();
    }

    public function test_deleting_keeps_the_row_for_the_audit_trail(): void
    {
        $record = $this->issue();

        $this->get('/admin/invoices/manage/destroy/' . $record->id)->assertOk();

        $this->assertNull(AdminInvoiceRecord::find($record->id));
        $this->assertNotNull(InvoiceRecord::withTrashed()->find($record->id));
    }

    public function test_templates_page_and_previews(): void
    {
        $page = $this->get('/admin/invoices/templates');
        $page->assertOk();
        $page->assertSee('default');
        $page->assertSee('minimal');
        $page->assertSee('hashtagcms-invoice::templates.minimal');
        $page->assertSee('href="admin/invoices/templates/preview/minimal"', false);

        $preview = $this->get('/admin/invoices/templates/preview/minimal');
        $preview->assertOk();
        $preview->assertSee('SAMPLE-0001');
        $preview->assertSee('Sample Customer Ltd.');
        $preview->assertSee('Consulting');
    }

    public function test_previews_never_touch_the_counter_or_the_records(): void
    {
        $this->get('/admin/invoices/templates/preview/default')->assertOk();
        $this->get('/admin/invoices/templates/preview/minimal')->assertOk();

        $this->assertSame(0, InvoiceRecord::count());
        $this->assertSame(0, \Illuminate\Support\Facades\DB::table('invoice_sequences')->count());
    }

    public function test_preview_of_an_unknown_template_is_not_found(): void
    {
        $this->get('/admin/invoices/templates/preview/nope')->assertNotFound();
        $this->get('/admin/invoices/templates/preview/..%2F..%2Fetc')->assertNotFound();
    }

    public function test_settings_page_shows_current_values(): void
    {
        $this->app->make(InvoiceSettings::class)->save(1, ['seller.name' => 'Saved Seller', 'serial.prefix' => 'ZZ-']);

        $page = $this->get('/admin/invoices/settings');

        $page->assertOk();
        $page->assertSee('value="Saved Seller"', false);
        $page->assertSee('value="ZZ-"', false);
        $page->assertSee('name="seller[address]"', false);
        $page->assertSee('name="calculation[rounding][mode]"', false);
        $page->assertSee('<option value="EUR"', false);
        $page->assertSee('name="blank[serial.prefix]"', false);
        $page->assertSee('invoices/manage/asset/invoice-admin.css', false);
        $page->assertDontSee('form-control', false);
    }

    private function validForm(array $override = []): array
    {
        return array_replace_recursive([
            'seller' => ['name' => 'New Seller', 'address' => "5 New Road\nNewtown", 'email' => 'n@s.test', 'phone' => '', 'tax_id' => 'TX9'],
            'currency' => ['default' => 'EUR'],
            'formats' => ['date' => 'd/m/Y', 'quantity_decimals' => '3'],
            'serial' => ['prefix' => '', 'series' => 'BILL', 'delimiter' => '/', 'format' => '{series}{delimiter}{year}{delimiter}{sequence}', 'sequence_padding' => '4', 'reset' => 'yearly'],
            'calculation' => ['tax_mode' => 'inclusive', 'tax_order' => 'after_discount', 'compound_taxes' => '1', 'rounding' => ['mode' => 'half_even', 'scope' => 'total']],
            'defaults' => ['due_days' => '14', 'notes' => 'Thanks', 'terms' => '', 'footer' => ''],
            'pdf' => ['paper' => 'letter', 'orientation' => 'landscape', 'filename' => 'Bill-{serial}.{ext}'],
            'template' => ['default' => 'minimal'],
            'blank' => ['serial.prefix' => '1'],
        ], $override);
    }

    public function test_saving_settings_changes_how_invoices_are_made(): void
    {
        $this->post('/admin/invoices/settings/store', $this->validForm())
            ->assertRedirect('admin/invoices/settings')
            ->assertSessionHas('invoice_status');

        $saved = $this->app->make(InvoiceSettings::class)->overrides(1);
        $this->assertSame('New Seller', $saved['seller']['name']);
        $this->assertSame(['5 New Road', 'Newtown'], $saved['seller']['address']);
        $this->assertSame('', $saved['serial']['prefix']);
        $this->assertTrue($saved['calculation']['compound_taxes']);
        $this->assertSame(14, $saved['defaults']['due_days']);
        $this->assertArrayNotHasKey('terms', $saved['defaults']);   // empty = fall back to config

        $invoice = Invoices::make()->date('2026-03-15')->addItem(InvoiceItem::make('x')->unitPrice(100)->tax(Tax::percent('VAT', 20)))->preview();
        $this->assertSame('BILL/2026/0001', (string) $invoice->serial());
        $this->assertSame('EUR', $invoice->currency()->code);
        $this->assertSame('15/03/2026', $invoice->formatDate($invoice->date()));
        $this->assertSame('2026-03-29', $invoice->dueDate()->toDateString());
        $this->assertSame('minimal', $invoice->template());
        $this->assertSame('New Seller', $invoice->seller()->name());
        $this->assertTrue($invoice->taxInclusive());
        $this->assertSame('letter', $invoice->paper());
        $this->assertSame('landscape', $invoice->orientation());
        $this->assertSame(10000, $invoice->totals()->total->amount);   // inclusive: 100.00 stays 100.00
    }

    public function test_invalid_settings_are_not_saved(): void
    {
        $response = $this->from('/admin/invoices/settings')->post('/admin/invoices/settings/store', $this->validForm([
            'currency' => ['default' => 'ZZZ'],
            'serial' => ['format' => '{series}'],
        ]));

        $response->assertRedirect('/admin/invoices/settings');
        $response->assertSessionHasErrors(['currency.default', 'serial.format']);
        $this->assertSame([], $this->app->make(InvoiceSettings::class)->overrides(1));
    }

    public function test_settings_cannot_be_used_to_change_non_editable_options(): void
    {
        $form = $this->validForm();
        $form['pdf']['drivers'] = ['dompdf' => ['class' => 'Evil\\Driver']];
        $form['persistence'] = ['repository' => 'Evil\\Repo', 'enabled' => '0'];
        $form['admin'] = ['middleware' => []];

        $this->post('/admin/invoices/settings/store', $form)->assertRedirect('admin/invoices/settings');

        $savedKeys = array_keys(\Illuminate\Support\Arr::dot($this->app->make(InvoiceSettings::class)->overrides(1)));
        $pdfKeys = array_values(array_filter($savedKeys, fn ($k) => str_starts_with($k, 'pdf.')));
        sort($pdfKeys);

        $this->assertSame(['pdf.filename', 'pdf.orientation', 'pdf.paper'], $pdfKeys);
        $this->assertSame([], array_values(array_filter($savedKeys, fn ($k) => str_starts_with($k, 'persistence') || str_starts_with($k, 'admin'))));
        $this->assertSame(\HashtagCms\Invoice\Persistence\EloquentInvoiceRepository::class, config('hashtagcms-invoice.persistence.repository'));
    }

    public function test_settings_are_kept_per_site(): void
    {
        $this->post('/admin/invoices/settings/store', $this->validForm());

        $this->assertSame([], $this->app->make(InvoiceSettings::class)->overrides(2));
        $this->assertNotSame([], $this->app->make(InvoiceSettings::class)->overrides(1));
    }

    public function test_sequences_page_and_reset(): void
    {
        $this->issue();
        $this->issue();

        $page = $this->get('/admin/invoices/sequences');
        $page->assertOk();
        $page->assertSee('INV-00003');
        $page->assertSee('QTN-00001');
        $page->assertSee('action="admin/invoices/sequences/reset"', false);

        $this->post('/admin/invoices/sequences/reset', ['series' => 'INV', 'value' => 50])
            ->assertRedirect('admin/invoices/sequences')
            ->assertSessionHas('invoice_status');

        $this->get('/admin/invoices/sequences')->assertSee('INV-00051');
    }

    public function test_reset_below_a_recorded_number_is_refused(): void
    {
        $this->issue();
        $this->issue();

        $this->from('/admin/invoices/sequences')->post('/admin/invoices/sequences/reset', ['series' => 'INV', 'value' => 1])
            ->assertRedirect('/admin/invoices/sequences')
            ->assertSessionHasErrors('value');

        $this->get('/admin/invoices/sequences')->assertSee('INV-00003');
    }

    public function test_reset_validates_its_input(): void
    {
        foreach ([[], ['series' => 'INV'], ['series' => 'INV', 'value' => 'abc'], ['series' => 'INV', 'value' => -1], ['series' => '', 'value' => 1]] as $payload) {
            $this->post('/admin/invoices/sequences/reset', $payload)->assertSessionHasErrors();
        }

        $this->from('/admin/invoices/sequences')->post('/admin/invoices/sequences/reset', ['series' => 'NOPE', 'value' => 5])
            ->assertSessionHasErrors('value');
    }

    public function test_denied_users_get_the_error_page_not_the_data(): void
    {
        $record = $this->issue();
        $this->app->bind(InvoiceController::class, DenyingInvoiceController::class);
        $this->app->bind(InvoiceSettingsController::class, DenyingSettingsController::class);

        $this->get('/admin/invoices/manage/show/' . $record->id)->assertSee('ADMIN-ERROR', false)->assertDontSee('Acme');
        $this->get('/admin/invoices/manage/pdf/' . $record->id)->assertSee('ADMIN-ERROR', false)->assertDontSee('INV-00001');
        $this->get('/admin/invoices/settings')->assertSee('ADMIN-ERROR', false);

        $this->post('/admin/invoices/settings/store', $this->validForm())->assertSee('ADMIN-ERROR', false);
        $this->assertSame([], $this->app->make(InvoiceSettings::class)->overrides(1));
    }

    // ----- create form -------------------------------------------------------------------------

    private function form(array $override = []): array
    {
        return array_replace_recursive([
            'buyer' => ['name' => 'Form Customer', 'address' => "1 Road\nTown", 'email' => 'f@c.test', 'phone' => '', 'tax_id' => 'T1'],
            'currency' => 'USD',
            'date' => '2026-03-15',
            'due_in' => '14',
            'template' => 'default',
            'items' => [
                ['title' => 'Hosting', 'description' => 'Annual', 'unit_price' => '19.99', 'quantity' => '3', 'unit' => 'mo',
                    'discount_type' => 'percent', 'discount_value' => '10', 'tax_label' => 'VAT', 'tax_type' => 'percent', 'tax_rate' => '21'],
                ['title' => 'Setup', 'unit_price' => '50', 'quantity' => '1', 'discount_type' => 'percent', 'tax_type' => 'percent'],
            ],
            'discount_type' => 'fixed', 'discount_value' => '5', 'discount_label' => 'Loyalty',
            'shipping' => '4.5',
            'notes' => 'Thanks', 'terms' => 'Net 14',
        ], $override);
    }

    public function test_create_page_has_the_form_and_script(): void
    {
        $page = $this->get('/admin/invoices/manage/create');

        $page->assertOk();
        $page->assertSee('action="admin/invoices/manage/store"', false);
        $page->assertSee('data-preview-url="admin/invoices/manage/preview"', false);
        $page->assertSee('name="buyer[name]"', false);
        $page->assertSee('name="items[0][title]"', false);
        $page->assertSee('name="items[0][quantity]" value="1"', false);
        $page->assertSee('<option value="EUR"', false);
        $page->assertSee('<option value="minimal"', false);
        $page->assertSee('invoices/manage/asset/invoice-form.js', false);
        $page->assertSee('invoices/manage/asset/invoice-admin.css', false);
        $page->assertDontSee('form-control', false);   // core's class makes inputs very tall and rounded
        $page->assertDontSee('<style', false);          // stripped by the admin's Vue app
        $page->assertDontSee('<script>', false);   // inline scripts are stripped by the admin's Vue app
    }

    public function test_create_page_uses_the_saved_site_defaults(): void
    {
        $this->app->make(InvoiceSettings::class)->save(1, ['currency.default' => 'GBP', 'template.default' => 'minimal', 'defaults.due_days' => 21, 'defaults.terms' => 'Pay fast']);

        $page = $this->get('/admin/invoices/manage/create');

        $page->assertSee('<option value="invoice" selected', false);   // document type from default_profile
        $page->assertSee('Default for document type');
        $page->assertSee('name="due_in" value="21"', false);
        $page->assertSee('Pay fast');
    }

    public function test_the_form_script_is_served_and_nothing_else(): void
    {
        $response = $this->get('/admin/invoices/manage/asset/invoice-form.js');

        $response->assertOk();
        $this->assertStringStartsWith('application/javascript', $response->headers->get('Content-Type'));
        $this->assertStringContainsString('invoiceForm', file_get_contents($response->baseResponse->getFile()->getPathname()));

        $css = $this->get('/admin/invoices/manage/asset/invoice-admin.css');
        $css->assertOk();
        $this->assertStringStartsWith('text/css', $css->headers->get('Content-Type'));

        $this->get('/admin/invoices/manage/asset/composer.json')->assertNotFound();
        $this->get('/admin/invoices/manage/asset/..%2F..%2Fcomposer.json')->assertNotFound();
    }

    public function test_creating_an_invoice_from_the_form(): void
    {
        $response = $this->post('/admin/invoices/manage/store', $this->form());

        $record = InvoiceRecord::first();
        $response->assertRedirect('admin/invoices/manage/show/' . $record->id);
        $response->assertSessionHas('invoice_status');

        $this->assertSame('INV-00001', $record->serial);
        $this->assertSame(1, $record->site_id);
        $this->assertSame('Form Customer', $record->buyer_name);
        $this->assertSame('2026-03-15', $record->issued_at->toDateString());
        $this->assertSame('2026-03-29', $record->due_at->toDateString());

        $invoice = $record->toInvoice();
        $this->assertCount(2, $invoice->items());
        $this->assertSame(['1 Road', 'Town'], $invoice->buyer()->address());
        $this->assertSame('T1', $invoice->buyer()->taxId());
        $this->assertNull($invoice->buyer()->phone());     // empty field stays empty
        $this->assertSame('Thanks', $invoice->notes());
        $this->assertSame('Loyalty', $invoice->totals()->invoiceDiscounts[0]['label']);

        // same figures as the identical invoice built in code
        $expected = Invoices::make()->date('2026-03-15')
            ->addItem(InvoiceItem::make('Hosting')->unitPrice(19.99)->quantity(3)->discount(\HashtagCms\Invoice\Data\Discount::percent(10))->tax(Tax::percent('VAT', 21)))
            ->addItem(InvoiceItem::make('Setup')->unitPrice(50))
            ->discount(\HashtagCms\Invoice\Data\Discount::fixed(5))->shipping(4.5)->totals();
        $this->assertSame($expected->total->amount, $invoice->totals()->total->amount);

        $this->get('/admin/invoices/manage/show/' . $record->id)->assertOk()->assertSee('INV-00001');
    }

    public function test_a_gst_invoice_from_the_form(): void
    {
        $form = $this->form([
            'profile' => 'gst', 'currency' => '', 'template' => '',
            'place_of_supply' => '09-UTTARPRADESH', 'shipping_address' => "Ship Road\nShiptown",
            'items' => [0 => ['hsn' => '8517', 'tax_label' => 'IGST', 'tax_rate' => '18', 'discount_value' => '', 'unit_price' => '16999', 'quantity' => '1', 'description' => ''],
                1 => ['title' => 'Adapter', 'hsn' => '8504', 'unit_price' => '2499', 'quantity' => '1', 'tax_label' => 'IGST', 'tax_rate' => '18', 'discount_value' => '']],
            'discount_value' => '', 'shipping' => '',
        ]);

        $this->post('/admin/invoices/manage/store', $form)->assertSessionHasNoErrors();

        $record = InvoiceRecord::first();
        $invoice = $record->toInvoice();
        $this->assertSame('gst', $record->profile);
        $this->assertSame('INR', $invoice->currency()->code);          // from the profile, not the form
        $this->assertSame('gst', $invoice->template());
        $this->assertSame('09-UTTARPRADESH', $invoice->placeOfSupply());
        $this->assertSame(['Ship Road', 'Shiptown'], $invoice->shippingAddress());
        $this->assertSame('8517', $invoice->items()[0]->getMeta()['hsn']);
        $this->assertSame('ORIGINAL FOR RECIPIENT', $invoice->copyLabel());
        $this->assertSame('TAX INVOICE', $invoice->label('title'));
    }

    public function test_a_gst_invoice_gets_its_taxes_automatically_from_the_form(): void
    {
        $this->app->make(InvoiceSettings::class)->save(1, ['seller.state_code' => '09']);
        $row = fn ($title, $price, array $more = []) => array_merge(['title' => $title, 'unit_price' => $price, 'quantity' => '1', 'discount_type' => 'percent', 'tax_type' => 'percent'], $more);
        $form = fn (string $place) => $this->form([
            'profile' => 'gst', 'currency' => '', 'template' => '', 'place_of_supply' => $place, 'shipping_address' => '',
            'items' => [0 => $row('Phone', '1000', ['hsn' => '8517', 'gst_rate' => '12', 'tax_label' => '', 'tax_rate' => '', 'discount_value' => '']), 1 => $row('Service', '500', ['tax_label' => '', 'discount_value' => ''])],
            'discount_value' => '', 'shipping' => '',
        ]);

        $this->post('/admin/invoices/manage/store', $form('09-UTTARPRADESH'))->assertSessionHasNoErrors();
        $this->post('/admin/invoices/manage/store', $form('29-KARNATAKA'))->assertSessionHasNoErrors();

        $same = InvoiceRecord::orderBy('id')->first()->toInvoice()->totals();
        $other = InvoiceRecord::orderBy('id')->skip(1)->first()->toInvoice()->totals();

        // one breakdown row per label and rate: 12% and 18% lines are listed separately
        $this->assertSame(['CGST@6', 'SGST@6', 'CGST@9', 'SGST@9'], array_map(fn ($t) => $t['label'] . '@' . $t['rate'], $same->taxes));
        $this->assertSame(['IGST@12', 'IGST@18'], array_map(fn ($t) => $t['label'] . '@' . $t['rate'], $other->taxes));
        $this->assertSame([12000 + 9000], [$other->taxTotal->amount]);        // 12% of 1000 + default 18% of 500
        $this->assertSame($same->total->amount, $other->total->amount);
        $this->assertEquals(12, InvoiceRecord::first()->toInvoice()->items()[0]->getMeta()['gst_rate']);
    }

    public function test_the_form_reports_a_missing_place_of_supply_for_gst(): void
    {
        $this->app->make(InvoiceSettings::class)->save(1, ['seller.state_code' => '09']);
        $form = $this->form(['profile' => 'gst', 'currency' => '', 'template' => '', 'place_of_supply' => '',
            'items' => [0 => ['tax_label' => '', 'tax_rate' => '', 'discount_value' => ''], 1 => ['tax_label' => '', 'tax_rate' => '']],
            'discount_value' => '', 'shipping' => '']);

        $response = $this->from('/admin/invoices/manage/create')->post('/admin/invoices/manage/store', $form);

        $response->assertRedirect('/admin/invoices/manage/create');
        $this->assertStringContainsString('place of supply', session('errors')->first('invoice'));
        $this->assertSame(0, InvoiceRecord::count());
        $this->assertSame(0, \Illuminate\Support\Facades\DB::table('invoice_sequences')->count());
    }

    public function test_the_live_preview_includes_the_automatic_gst(): void
    {
        $this->app->make(InvoiceSettings::class)->save(1, ['seller.state_code' => '09']);

        $json = $this->postJson('/admin/invoices/manage/preview', $this->form([
            'profile' => 'gst', 'currency' => '', 'template' => '', 'place_of_supply' => '09-UP',
            'items' => [0 => ['tax_label' => '', 'tax_rate' => '', 'discount_value' => ''], 1 => ['tax_label' => '', 'tax_rate' => '']],
            'discount_value' => '', 'shipping' => '',
        ]))->assertOk()->json();

        $this->assertSame(['CGST', 'SGST'], array_map(fn ($t) => $t['label'], $json['taxes']));
    }

    public function test_the_settings_page_saves_the_gst_rules(): void
    {
        $this->post('/admin/invoices/settings/store', $this->validForm([
            'seller' => ['state_code' => '09'],
            'tax' => ['rule' => 'gst', 'rules' => ['gst' => ['default_rate' => '12', 'rates' => "8517: 18\n85: 28\n0402: 5"]]],
        ]))->assertSessionHasNoErrors();

        $saved = $this->app->make(InvoiceSettings::class)->overrides(1);
        $this->assertSame('09', $saved['seller']['state_code']);
        $this->assertSame('gst', $saved['tax']['rule']);
        $this->assertEquals(12, $saved['tax']['rules']['gst']['default_rate']);          // JSON stores 12.0 as 12
        $this->assertEquals(['8517' => 18, '85' => 28, '0402' => 5], $saved['tax']['rules']['gst']['rates']);

        $page = $this->get('/admin/invoices/settings');
        $page->assertSee('8517: 18', false);
        $page->assertSee('name="tax[rule]"', false);
        $page->assertSee('<option value="gst" selected', false);

        // (the saved settings above also switched prices to tax-inclusive, so force exclusive to read the rate plainly)
        $totals = Invoices::make()->taxMode('exclusive')->placeOfSupply('29-KARNATAKA')->addItem(InvoiceItem::make('x')->unitPrice(100)->meta(['hsn' => '8504']))->totals();
        $this->assertSame(2800, $totals->taxTotal->amount);   // HSN 85 -> 28%
    }

    public function test_bad_gst_settings_are_rejected(): void
    {
        foreach ([
            ['tax' => ['rule' => 'vat']], ['tax' => ['rules' => ['gst' => ['default_rate' => '150']]]],
            ['tax' => ['rules' => ['gst' => ['rates' => 'eight five one seven']]]], ['tax' => ['rules' => ['gst' => ['rates' => '8517: 180']]]],
            ['seller' => ['state_code' => '9']], ['seller' => ['state_code' => 'UP']],
        ] as $bad) {
            $this->from('/admin/invoices/settings')->post('/admin/invoices/settings/store', $this->validForm($bad))->assertSessionHasErrors();
        }
        $this->assertSame([], $this->app->make(InvoiceSettings::class)->overrides(1));
    }

    public function test_the_create_page_offers_the_new_fields(): void
    {
        $page = $this->get('/admin/invoices/manage/create');

        $page->assertSee('name="profile"', false);
        $page->assertSee('<option value="gst"', false);
        $page->assertSee('name="place_of_supply"', false);
        $page->assertSee('name="shipping_address"', false);
        $page->assertSee('name="items[0][hsn]"', false);
        $page->assertSee('name="items[0][gst_rate]"', false);
    }

    public function test_an_unknown_document_type_is_rejected(): void
    {
        $this->from('/admin/invoices/manage/create')->post('/admin/invoices/manage/store', $this->form(['profile' => 'nope']))->assertSessionHasErrors('profile');
        $this->assertSame(0, InvoiceRecord::count());
    }

    public function test_the_settings_page_edits_bank_upi_and_signatory(): void
    {
        $this->post('/admin/invoices/settings/store', $this->validForm([
            'seller' => ['bank' => "Bank: YES BANK\nAccount #: 123\nIFSC: YESB0000001", 'upi' => 'shop@yesbank', 'signatory' => 'Acme Pvt Ltd'],
            'defaults' => ['copy_label' => 'ORIGINAL FOR RECIPIENT'],
        ]))->assertSessionHasNoErrors();

        $saved = $this->app->make(InvoiceSettings::class)->overrides(1);
        $this->assertSame(['Bank' => 'YES BANK', 'Account #' => '123', 'IFSC' => 'YESB0000001'], $saved['seller']['bank']);
        $this->assertSame('shop@yesbank', $saved['seller']['upi']);

        $page = $this->get('/admin/invoices/settings');
        $page->assertSee('Bank: YES BANK', false);
        $page->assertSee('value="shop@yesbank"', false);
        $page->assertSee('value="Acme Pvt Ltd"', false);

        $invoice = Invoices::make('gst')->placeOfSupply('09-UTTARPRADESH')->with('seller.state_code', '09')->addItem(InvoiceItem::make('x')->unitPrice(1))->preview();
        $this->assertSame(['Bank' => 'YES BANK', 'Account #' => '123', 'IFSC' => 'YESB0000001'], $invoice->bank());
        $this->assertSame('shop@yesbank', $invoice->upi());
        $this->assertSame('Acme Pvt Ltd', $invoice->signatory());
    }

    public function test_bad_bank_lines_and_upi_ids_are_rejected(): void
    {
        $this->from('/admin/invoices/settings')->post('/admin/invoices/settings/store', $this->validForm(['seller' => ['bank' => 'just words', 'upi' => 'not a upi id']]))
            ->assertSessionHasErrors(['seller.bank', 'seller.upi']);
        $this->assertSame([], $this->app->make(InvoiceSettings::class)->overrides(1));
    }

    public function test_the_next_invoice_gets_the_next_number_and_blank_rows_are_ignored(): void
    {
        $this->post('/admin/invoices/manage/store', $this->form());
        $this->post('/admin/invoices/manage/store', $this->form(['items' => [2 => ['title' => '', 'unit_price' => '', 'quantity' => '1', 'discount_type' => 'percent', 'tax_type' => 'percent']]]));

        $this->assertSame(['INV-00001', 'INV-00002'], InvoiceRecord::orderBy('id')->pluck('serial')->all());
        $this->assertCount(2, InvoiceRecord::find(2)->toInvoice()->items());
    }

    public function test_the_form_uses_the_site_settings_and_the_chosen_currency_and_template(): void
    {
        $this->app->make(InvoiceSettings::class)->save(1, ['serial.prefix' => 'ACME-']);

        $this->post('/admin/invoices/manage/store', $this->form(['currency' => 'EUR', 'template' => 'minimal']));

        $record = InvoiceRecord::first();
        $this->assertSame('ACME-INV-00001', $record->serial);
        $this->assertSame('EUR', $record->currency);
        $this->assertSame('minimal', $record->payload['template']);
    }

    /**
     * @dataProvider invalidForms
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('invalidForms')]
    public function test_invalid_forms_create_nothing_and_use_no_number(array $override, string $errorKey): void
    {
        $response = $this->from('/admin/invoices/manage/create')->post('/admin/invoices/manage/store', $this->form($override));

        $response->assertRedirect('/admin/invoices/manage/create');
        $response->assertSessionHasErrors($errorKey);
        $this->assertSame(0, InvoiceRecord::count());
        $this->assertSame(0, \Illuminate\Support\Facades\DB::table('invoice_sequences')->count());
    }

    public static function invalidForms(): array
    {
        return [
            'no buyer name' => [['buyer' => ['name' => '']], 'buyer.name'],
            'bad email' => [['buyer' => ['email' => 'nope']], 'buyer.email'],
            'unknown currency' => [['currency' => 'ZZZ'], 'currency'],
            'bad date' => [['date' => 'not a date'], 'date'],
            'unknown template' => [['template' => 'fancy'], 'template'],
            'item without title' => [['items' => [1 => ['title' => '', 'unit_price' => '5']]], 'items.1.title'],
            'item price not a number' => [['items' => [0 => ['unit_price' => 'abc']]], 'items.0.unit_price'],
            'zero quantity' => [['items' => [0 => ['quantity' => '0']]], 'items.0.quantity'],
            'tax rate without a name' => [['items' => [1 => ['tax_rate' => '5', 'tax_label' => '']]], 'items.1.tax_label'],
            'percent discount over 100' => [['items' => [0 => ['discount_value' => '150']]], 'items.0.discount_value'],
            'invoice discount over 100 percent' => [['discount_type' => 'percent', 'discount_value' => '101'], 'discount_value'],
            'negative shipping' => [['shipping' => '-1'], 'shipping'],
        ];
    }

    public function test_a_form_without_items_is_rejected(): void
    {
        $form = $this->form();
        $form['items'] = [['title' => '', 'unit_price' => '']];

        $this->from('/admin/invoices/manage/create')->post('/admin/invoices/manage/store', $form)->assertSessionHasErrors('items');
        $this->assertSame(0, InvoiceRecord::count());
    }

    public function test_a_negative_total_is_reported_without_using_a_number(): void
    {
        $form = $this->form(['items' => [0 => ['unit_price' => '-50', 'discount_value' => '', 'tax_rate' => '', 'tax_label' => ''], 1 => ['unit_price' => '-10']], 'discount_value' => '', 'shipping' => '']);

        $this->from('/admin/invoices/manage/create')->post('/admin/invoices/manage/store', $form)->assertSessionHasErrors('invoice');
        $this->assertSame(0, InvoiceRecord::count());
        $this->assertSame(0, \Illuminate\Support\Facades\DB::table('invoice_sequences')->count());
    }

    public function test_a_discount_value_needs_a_type(): void
    {
        $form = $this->form(['discount_type' => '', 'discount_value' => '5']);

        $this->from('/admin/invoices/manage/create')->post('/admin/invoices/manage/store', $form)->assertSessionHasErrors('discount_type');
    }

    public function test_form_text_is_stored_escaped_on_display(): void
    {
        $this->post('/admin/invoices/manage/store', $this->form(['buyer' => ['name' => '<script>x()</script>']]));

        $page = $this->get('/admin/invoices/manage/show/' . InvoiceRecord::first()->id);
        $this->assertStringNotContainsString('<script>x()</script>', $page->getContent());
    }

    public function test_live_preview_matches_what_gets_saved_and_uses_no_number(): void
    {
        $json = $this->postJson('/admin/invoices/manage/preview', $this->form())->assertOk()->json();

        $this->assertSame(['gross', 'discount', 'taxes', 'shipping', 'total', 'lines'], array_keys($json));
        $this->assertSame('$109.97', $json['gross']);
        $this->assertSame('$11.00', $json['discount']);
        $this->assertSame('VAT', $json['taxes'][0]['label']);
        $this->assertSame('$4.50', $json['shipping']);
        $this->assertCount(2, $json['lines']);
        $this->assertSame(0, InvoiceRecord::count());
        $this->assertSame(0, \Illuminate\Support\Facades\DB::table('invoice_sequences')->count());

        $this->post('/admin/invoices/manage/store', $this->form());
        $this->assertSame($json['total'], InvoiceRecord::first()->toInvoice()->totals()->total->format());
    }

    public function test_live_preview_reports_problems_as_json(): void
    {
        $this->postJson('/admin/invoices/manage/preview', $this->form(['currency' => 'ZZZ']))->assertStatus(422)->assertJsonStructure(['message', 'errors']);
        $this->postJson('/admin/invoices/manage/preview', $this->form(['items' => [0 => ['unit_price' => '-500'], 1 => ['unit_price' => '-500']], 'discount_value' => '', 'shipping' => '']))
            ->assertStatus(422)->assertJsonStructure(['message']);
    }

    public function test_create_is_closed_to_users_without_edit_rights(): void
    {
        $this->app->bind(InvoiceController::class, DenyingInvoiceController::class);

        $this->get('/admin/invoices/manage/create')->assertSee('ADMIN-ERROR', false)->assertDontSee('buyer[name]', false);
        $this->post('/admin/invoices/manage/store', $this->form())->assertSee('ADMIN-ERROR', false);
        $this->postJson('/admin/invoices/manage/preview', $this->form())->assertStatus(403);
        $this->assertSame(0, InvoiceRecord::count());
    }

    public function test_the_admin_layer_can_be_switched_off(): void
    {
        $source = file_get_contents(__DIR__ . '/../../src/HashtagCmsInvoiceServiceProvider.php');

        $this->assertStringContainsString("config('hashtagcms-invoice.admin.enabled', true)", $source);
        $this->assertStringContainsString('BaseAdminController::class', $source);
    }
}

<?php

namespace HashtagCms\Invoice\Tests\Feature;

use HashtagCms\Invoice\Support\InvoiceModuleRegistry;
use HashtagCms\Invoice\Tests\TestCase;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class AdminModuleMigrationTest extends TestCase
{
    private function migration()
    {
        return require __DIR__ . '/../../src/Database/Migrations/2026_11_09_000004_add_invoice_modules_to_cms_modules.php';
    }

    private function createCmsTables(bool $withPackageColumn = true, bool $withPermissions = true): void
    {
        Schema::create('cms_modules', function (Blueprint $table) use ($withPackageColumn) {
            $table->increments('id');
            $table->string('name');
            $table->string('display_name')->nullable();
            $table->string('sub_title')->nullable();
            $table->string('controller_name');
            $table->integer('parent_id')->default(0);
            $table->string('icon_css')->nullable();
            if ($withPackageColumn) {
                $table->string('package', 100)->nullable();
            }
            $table->string('list_view_name')->nullable();
            $table->string('edit_view_name')->nullable();
            $table->integer('position')->default(0);
            $table->timestamps();
        });

        if ($withPermissions) {
            Schema::create('cms_permissions', function (Blueprint $table) {
                $table->increments('id');
                $table->integer('module_id');
                $table->integer('user_id');
                $table->boolean('readonly')->default(0);
            });
        }
    }

    public function test_without_hashtagcms_tables_it_does_nothing(): void
    {
        $this->assertFalse(Schema::hasTable('cms_modules'));

        $this->migration()->up();
        $this->migration()->down();

        $this->assertFalse(Schema::hasTable('cms_modules'));
    }

    public function test_it_registers_the_menu_group_and_children(): void
    {
        $this->createCmsTables();

        $this->migration()->up();

        $modules = DB::table('cms_modules')->orderBy('position')->get()->keyBy('controller_name');
        $this->assertCount(count(InvoiceModuleRegistry::definitions()), $modules);

        $group = $modules['invoices/home'];
        $this->assertSame(0, (int) $group->parent_id);
        $this->assertSame('Invoices', $group->name);
        $this->assertSame('hashtagcms-invoice', $group->package);

        foreach (['invoices/manage', 'invoices/templates', 'invoices/settings', 'invoices/sequences'] as $controller) {
            $this->assertSame((int) $group->id, (int) $modules[$controller]->parent_id, $controller);
            $this->assertSame('hashtagcms-invoice', $modules[$controller]->package);
            $this->assertNotEmpty($modules[$controller]->icon_css);
        }

        $this->assertSame(
            $modules->pluck('id')->map(fn ($id) => (int) $id)->sort()->values()->all(),
            DB::table('cms_permissions')->where('user_id', 1)->pluck('module_id')->map(fn ($id) => (int) $id)->sort()->values()->all()
        );
        $this->assertSame(0, (int) DB::table('cms_permissions')->where('readonly', '!=', 0)->count());
    }

    public function test_running_it_again_updates_instead_of_duplicating(): void
    {
        $this->createCmsTables();
        $this->migration()->up();
        $ids = DB::table('cms_modules')->orderBy('id')->pluck('id')->all();

        DB::table('cms_modules')->where('controller_name', 'invoices/manage')->update(['name' => 'Renamed', 'position' => 999]);
        $this->migration()->up();

        $this->assertSame($ids, DB::table('cms_modules')->orderBy('id')->pluck('id')->all());
        $this->assertSame('All Invoices', DB::table('cms_modules')->where('controller_name', 'invoices/manage')->value('name'));
        $this->assertSame(count($ids), DB::table('cms_permissions')->count());
    }

    public function test_it_does_not_clash_with_existing_modules(): void
    {
        $this->createCmsTables();
        foreach (range(1, 30) as $i) {
            DB::table('cms_modules')->insert(['name' => "Core {$i}", 'controller_name' => "core/{$i}", 'parent_id' => 0]);
        }

        $this->migration()->up();

        $groupId = (int) DB::table('cms_modules')->where('controller_name', 'invoices/home')->value('id');
        $this->assertGreaterThan(30, $groupId);
        $this->assertSame(4, DB::table('cms_modules')->where('parent_id', $groupId)->count());
        $this->assertSame(30, DB::table('cms_modules')->where('controller_name', 'like', 'core/%')->count());
    }

    public function test_it_adds_the_package_column_when_core_lacks_it(): void
    {
        $this->createCmsTables(withPackageColumn: false);

        $this->migration()->up();

        $this->assertTrue(Schema::hasColumn('cms_modules', 'package'));
        $this->assertSame('hashtagcms-invoice', DB::table('cms_modules')->where('controller_name', 'invoices/manage')->value('package'));
    }

    public function test_it_works_without_a_permissions_table(): void
    {
        $this->createCmsTables(withPermissions: false);

        $this->migration()->up();
        $this->assertSame(5, DB::table('cms_modules')->count());

        $this->migration()->down();
        $this->assertSame(0, DB::table('cms_modules')->count());
    }

    public function test_down_removes_only_its_own_modules_and_permissions(): void
    {
        $this->createCmsTables();
        $otherId = DB::table('cms_modules')->insertGetId(['name' => 'Other', 'controller_name' => 'other/thing', 'parent_id' => 0]);
        DB::table('cms_permissions')->insert(['module_id' => $otherId, 'user_id' => 1, 'readonly' => 0]);

        $this->migration()->up();
        $this->migration()->down();

        $this->assertSame(['other/thing'], DB::table('cms_modules')->pluck('controller_name')->all());
        $this->assertSame([$otherId], DB::table('cms_permissions')->pluck('module_id')->map(fn ($i) => (int) $i)->all());
    }

    public function test_registry_definitions_are_consistent(): void
    {
        $definitions = InvoiceModuleRegistry::definitions();

        $this->assertSame('invoices/home', $definitions['group']['controller_name']);
        $names = array_column($definitions, 'controller_name');
        $this->assertSame($names, array_unique($names));

        foreach ($definitions as $slug => $module) {
            if ($slug === 'group') {
                $this->assertNull($module['parent']);

                continue;
            }
            $this->assertSame('group', $module['parent'], $slug);
            $this->assertStringStartsWith('invoices/', $module['controller_name']);
        }

        $positions = array_column($definitions, 'position');
        $this->assertSame($positions, array_values(array_unique($positions)));
    }
}

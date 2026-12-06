<?php

use HashtagCms\Invoice\Support\InvoiceModuleRegistry;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Not a HashtagCMS install: nothing to register (the package works as a plain library).
        if (! Schema::hasTable('cms_modules')) {
            return;
        }

        if (! Schema::hasColumn('cms_modules', 'package')) {
            Schema::table('cms_modules', function (Blueprint $table) {
                $table->string('package', 100)->nullable()->after('icon_css');
            });
        }

        $modules = InvoiceModuleRegistry::definitions();
        $timestamp = now();
        $hasPermissions = Schema::hasTable('cms_permissions');

        $slugToId = [];

        foreach ($modules as $slug => $module) {
            $parentId = 0;
            if (! empty($module['parent'])) {
                $parentId = $slugToId[$module['parent']] ?? (int) DB::table('cms_modules')
                    ->where('controller_name', $modules[$module['parent']]['controller_name'] ?? '')
                    ->value('id');
            }

            $data = [
                'name' => $module['name'],
                'display_name' => $module['name'],
                'sub_title' => $module['description'] ?? null,
                'controller_name' => $module['controller_name'],
                'parent_id' => $parentId,
                'icon_css' => $module['icon'],
                'list_view_name' => $module['list_view_name'] ?? null,
                'edit_view_name' => $module['edit_view_name'] ?? null,
                'package' => InvoiceModuleRegistry::PACKAGE_NAME,
                'position' => $module['position'] ?? 0,
                'updated_at' => $timestamp,
            ];

            $existing = DB::table('cms_modules')->where('controller_name', $module['controller_name'])->first();

            if ($existing) {
                DB::table('cms_modules')->where('id', $existing->id)->update($data);
                $id = $existing->id;
            } else {
                $data['created_at'] = $timestamp;
                $id = DB::table('cms_modules')->insertGetId($data);
            }

            $slugToId[$slug] = $id;

            if ($hasPermissions) {
                // Give user 1 (the first admin) the module, but only once that user exists: on a fresh
                // install the migrations run before any user is created, and the foreign key would fail.
                if (! Schema::hasTable('users') || DB::table('users')->where('id', 1)->exists()) {
                    DB::table('cms_permissions')->updateOrInsert(
                        ['module_id' => $id, 'user_id' => 1],
                        ['readonly' => 0]
                    );
                }
            }
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('cms_modules')) {
            return;
        }

        $names = array_column(InvoiceModuleRegistry::definitions(), 'controller_name');
        $ids = DB::table('cms_modules')->whereIn('controller_name', $names)->pluck('id')->all();

        if ($ids !== [] && Schema::hasTable('cms_permissions')) {
            DB::table('cms_permissions')->whereIn('module_id', $ids)->delete();
        }

        DB::table('cms_modules')->whereIn('controller_name', $names)->delete();
    }
};

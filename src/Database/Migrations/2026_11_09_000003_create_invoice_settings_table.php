<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function getConnection(): ?string
    {
        return config('hashtagcms-invoice.database.connection') ?: null;
    }

    public function up(): void
    {
        $table = (string) config('hashtagcms-invoice.database.tables.settings', 'invoice_settings');

        if (Schema::connection($this->getConnection())->hasTable($table)) {
            return;
        }

        Schema::connection($this->getConnection())->create($table, function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('site_id')->default(1);
            $table->string('setting_key', 150);
            $table->text('value')->nullable();
            $table->timestamps();

            $table->unique(['site_id', 'setting_key']);
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->dropIfExists(
            (string) config('hashtagcms-invoice.database.tables.settings', 'invoice_settings')
        );
    }
};

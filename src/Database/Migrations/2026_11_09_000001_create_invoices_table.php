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
        $table = (string) config('hashtagcms-invoice.database.tables.invoices', 'invoices');

        if (Schema::connection($this->getConnection())->hasTable($table)) {
            return;
        }

        Schema::connection($this->getConnection())->create($table, function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('site_id')->default(1);
            $table->string('serial');
            $table->string('series', 64);
            $table->unsignedBigInteger('sequence')->default(0);
            $table->string('profile', 64)->nullable();
            $table->string('status', 32)->default('issued');
            $table->string('buyer_name')->nullable();
            $table->string('buyer_email')->nullable();
            $table->string('currency', 8);
            $table->decimal('net_amount', 24, 8)->default(0);
            $table->decimal('tax_amount', 24, 8)->default(0);
            $table->decimal('total_amount', 24, 8)->default(0);
            $table->date('issued_at');
            $table->date('due_at')->nullable();
            $table->json('payload');
            $table->string('disk', 64)->nullable();
            $table->string('path', 500)->nullable();
            $table->timestamps();
            $table->softDeletes();

            // A serial number is unique per site, soft-deleted rows included.
            $table->unique(['site_id', 'serial']);
            $table->index(['site_id', 'issued_at']);
            $table->index(['site_id', 'series']);
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->dropIfExists(
            (string) config('hashtagcms-invoice.database.tables.invoices', 'invoices')
        );
    }
};

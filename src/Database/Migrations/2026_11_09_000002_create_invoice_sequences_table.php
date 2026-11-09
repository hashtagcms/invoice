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
        $table = (string) config('hashtagcms-invoice.database.tables.sequences', 'invoice_sequences');

        if (Schema::connection($this->getConnection())->hasTable($table)) {
            return;
        }

        Schema::connection($this->getConnection())->create($table, function (Blueprint $table) {
            $table->id();
            $table->string('counter_key', 191)->unique();
            $table->unsignedBigInteger('counter')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->dropIfExists(
            (string) config('hashtagcms-invoice.database.tables.sequences', 'invoice_sequences')
        );
    }
};

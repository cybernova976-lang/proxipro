<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tool_documents', function (Blueprint $table) {
            $table->boolean('is_draft')->default(false);
        });
        foreach (['pro_quotes', 'pro_invoices'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                // An issued document remains in the register even if the source is removed.
                $table->uuid('tool_document_id')->nullable()->unique();
            });
        }
    }

    public function down(): void
    {
        foreach (['pro_quotes', 'pro_invoices'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->dropUnique(['tool_document_id']);
                $table->dropColumn('tool_document_id');
            });
        }
        Schema::table('tool_documents', fn (Blueprint $table) => $table->dropColumn('is_draft'));
    }
};

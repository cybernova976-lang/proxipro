<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('einvoice_followups', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('document_id')->constrained('electronic_documents')->cascadeOnDelete();
            $table->string('state', 64);
            $table->string('action', 16);
            $table->text('note')->nullable();
            $table->timestamp('created_at');
            $table->index(['user_id', 'document_id']);
        });
        Schema::create('pro_catalog_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('key', 64);
            $table->string('description', 500);
            $table->decimal('price', 12, 2);
            $table->decimal('vat', 5, 2)->nullable();
            $table->timestamp('created_at');
            $table->unique(['user_id', 'key']);
        });
        Schema::create('pro_legacy_files', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('key', 64);
            $table->string('digest', 64);
            $table->text('label');
            $table->longText('content');
            $table->timestamp('created_at');
            $table->unique(['user_id', 'digest']);
            $table->unique(['user_id', 'key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pro_legacy_files');
        Schema::dropIfExists('pro_catalog_items');
        Schema::dropIfExists('einvoice_followups');
    }
};

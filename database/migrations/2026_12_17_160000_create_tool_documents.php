<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tool_documents', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('kind', 12);
            $table->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete();
            $table->char('browser_hash', 64);
            $table->char('fingerprint', 64)->unique();
            $table->longText('payload');
            $table->boolean('is_free')->default(false);
            $table->string('stripe_session_id')->nullable()->unique();
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'kind', 'created_at']);
            $table->index('updated_at');
        });
        // A single atomic claim per type and browser/account survives draft cleanup.
        Schema::create('tool_document_claims', function (Blueprint $table) {
            $table->char('claim', 64)->primary();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tool_document_claims');
        Schema::dropIfExists('tool_documents');
    }
};

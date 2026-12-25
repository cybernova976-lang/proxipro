<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('einvoice_grants', function (Blueprint $table) {
            $table->string('scope_siret', 14)->nullable();
            $table->boolean('allow_sync')->default(false);
            $table->boolean('allow_reports')->default(false);
            $table->unsignedInteger('monthly_limit')->default(0);
        });
        Schema::table('super_pdp_connections', function (Blueprint $table) {
            $table->unsignedBigInteger('auto_grant_id')->nullable();
        });
        Schema::create('einvoice_auto_usage', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('grant_id');
            $table->string('month', 7);
            $table->char('siren', 9);
            $table->string('direction', 12);
            $table->char('operation', 64)->unique();
            $table->timestamp('created_at');
            $table->index(['month', 'siren']);
        });
        Schema::create('einvoice_report_tasks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('document_id')->constrained('electronic_documents')->cascadeOnDelete();
            $table->unsignedBigInteger('grant_id');
            $table->char('binding', 64);
            $table->string('state', 14);
            $table->timestamp('due_at');
            $table->timestamps();
            $table->unique(['grant_id', 'document_id']);
            $table->index(['state', 'due_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('einvoice_report_tasks');
        Schema::dropIfExists('einvoice_auto_usage');
        Schema::table('super_pdp_connections', fn (Blueprint $table) => $table->dropColumn('auto_grant_id'));
        Schema::table('einvoice_grants', fn (Blueprint $table) => $table->dropColumn(['scope_siret', 'allow_sync', 'allow_reports', 'monthly_limit']));
    }
};

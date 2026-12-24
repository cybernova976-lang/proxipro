<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('einvoice_onboardings', function (Blueprint $table) {
            $table->foreignId('user_id')->primary()->constrained()->cascadeOnDelete();
            $table->char('siren', 9);
            $table->string('stage', 24)->index();
            $table->uuid('attempt')->nullable();
            $table->timestamp('updated_at');
        });

        Schema::create('einvoice_usage', function (Blueprint $table) {
            $table->char('month', 7);
            $table->unsignedBigInteger('company_id');
            $table->char('siren', 9);
            $table->unsignedInteger('invoice_count');
            $table->unsignedInteger('kyb_count');
            $table->timestamp('imported_at');
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->primary(['month', 'company_id']);
            $table->unique(['month', 'siren']);
        });

        Schema::create('einvoice_grants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedBigInteger('connection_id');
            $table->unsignedBigInteger('company_id');
            $table->char('siren', 9);
            $table->char('client_ref', 64);
            $table->boolean('send');
            $table->boolean('receive');
            $table->string('action', 16);
            $table->timestamp('created_at');
            $table->index(['user_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('einvoice_grants');
        Schema::dropIfExists('einvoice_usage');
        Schema::dropIfExists('einvoice_onboardings');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('einvoice_trust_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedBigInteger('grant_id');
            $table->string('siret', 14);
            $table->boolean('trusted');
            $table->timestamp('created_at');
            $table->index(['user_id', 'grant_id', 'id']);
        });
        Schema::create('einvoice_approvals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedBigInteger('trust_id')->nullable();
            $table->string('action', 30);
            $table->char('siren', 9);
            $table->char('fingerprint', 64)->index();
            $table->text('summary');
            $table->unsignedInteger('estimated_cents');
            $table->string('state', 16);
            $table->timestamp('created_at');
            $table->timestamp('expires_at');
            $table->timestamp('decided_at')->nullable();
            $table->timestamp('used_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->index(['state', 'expires_at']);
            $table->index(['user_id', 'id']);
        });
        Schema::table('super_pdp_connections', function (Blueprint $table) {
            $table->uuid('controlled_ref')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('super_pdp_connections', fn (Blueprint $table) => $table->dropColumn('controlled_ref'));
        Schema::dropIfExists('einvoice_approvals');
        Schema::dropIfExists('einvoice_trust_events');
    }
};

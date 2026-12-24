<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('einvoice_trials', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('siren', 9)->unique();
            $table->string('siret', 14);
            $table->uuid('revision');
            $table->timestamp('invited_at');
            $table->timestamp('accepted_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->timestamp('paused_at')->nullable();
            $table->unsignedInteger('limit_cents')->default(0);
            $table->unsignedInteger('reserved_cents')->default(0);
            $table->string('permissions')->default('[]');
            $table->unsignedInteger('sequence')->default(0);
            $table->text('exercise')->nullable();
            $table->string('stage', 24)->default('new');
            $table->timestamp('played_at')->nullable();
            $table->unsignedInteger('completed')->default(0);
            $table->unsignedInteger('incidents')->default(0);
            $table->unsignedTinyInteger('rating')->nullable();
            $table->text('feedback')->nullable();
            $table->timestamp('feedback_at')->nullable();
        });
        Schema::create('einvoice_trial_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('trial_id')->constrained('einvoice_trials')->cascadeOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action', 24);
            $table->string('detail')->nullable();
            $table->unsignedInteger('cents')->default(0);
            $table->timestamp('created_at')->index();
            $table->unique(['trial_id', 'action', 'detail'], 'trial_charge_once');
        });
        // A single row serializes reservations across companies, including on separate web replicas.
        Schema::create('einvoice_trial_budget', function (Blueprint $table) {
            $table->id();
            $table->string('month', 7)->nullable();
            $table->unsignedInteger('reserved_cents')->default(0);
        });
        DB::table('einvoice_trial_budget')->insert(['id' => 1]);
    }

    public function down(): void
    {
        Schema::dropIfExists('einvoice_trial_budget');
        Schema::dropIfExists('einvoice_trial_events');
        Schema::dropIfExists('einvoice_trials');
    }
};

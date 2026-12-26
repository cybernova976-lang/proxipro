<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('principal_factors', function (Blueprint $table) {
            $table->foreignId('user_id')->primary()->constrained()->cascadeOnDelete();
            $table->text('secret')->nullable();
            $table->json('recovery')->nullable();
            $table->unsignedBigInteger('last_step')->default(0);
            $table->unsignedInteger('generation')->default(1);
            $table->boolean('reset_required')->default(false);
            $table->timestamp('enrolled_at')->nullable();
        });
        Schema::create('principal_devices', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('fingerprint', 64)->unique();
            $table->string('browser', 100);
            $table->string('ip_hash', 64);
            $table->string('network', 64);
            $table->string('country', 2)->nullable();
            $table->timestamp('trusted_until')->nullable();
            $table->timestamps();
        });
        Schema::create('principal_sessions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('device_id')->constrained('principal_devices')->cascadeOnDelete();
            $table->string('method', 24);
            $table->string('browser', 100);
            $table->string('network', 64);
            $table->string('country', 2)->nullable();
            $table->timestamp('started_at');
            $table->timestamp('last_seen_at');
            $table->timestamp('closed_at')->nullable();
        });
        Schema::create('principal_notices', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('event', 32);
            $table->text('payload')->nullable();
            $table->string('mail_status', 16)->default('pending');
            $table->string('sms_status', 16)->default('off');
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->timestamp('due_at')->nullable()->index();
            $table->timestamp('handled_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['principal_notices', 'principal_sessions', 'principal_devices', 'principal_factors'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};

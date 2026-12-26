<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('security_alert_preferences', function (Blueprint $table) {
            $table->foreignId('user_id')->primary()->constrained()->cascadeOnDelete();
            $table->string('mode', 12)->default('mail');
            $table->string('phone_ref', 64)->nullable();
            $table->timestamp('checked_at')->nullable();
        });
        Schema::create('security_alert_deliveries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->json('kinds');
            $table->timestamp('occurred_at');
            $table->string('phone_ref', 64)->nullable();
            $table->string('sms_status', 16)->default('off');
            $table->string('mail_status', 16)->default('pending');
            $table->unsignedTinyInteger('mail_attempts')->default(0);
            $table->timestamp('due_at')->nullable()->index();
            $table->timestamps();
            $table->index(['user_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('security_alert_deliveries');
        Schema::dropIfExists('security_alert_preferences');
    }
};

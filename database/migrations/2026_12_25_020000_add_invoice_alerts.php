<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('einvoice_trust_events', function (Blueprint $table) {
            $table->unsignedInteger('daily_limit')->default(30);
        });
        Schema::table('einvoice_approvals', function (Blueprint $table) {
            $table->index(['siren', 'action', 'used_at'], 'fx_daily_usage');
        });
        Schema::create('einvoice_alert_settings', function (Blueprint $table) {
            $table->id();
            $table->text('channels')->nullable();
            $table->unsignedInteger('sms_limit')->default(0);
            $table->unsignedInteger('sms_used')->default(0);
            $table->string('sms_month', 7)->nullable();
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->timestamp('updated_at')->nullable();
        });
        DB::table('einvoice_alert_settings')->insert(['id' => 1]);
        Schema::create('einvoice_contacts', function (Blueprint $table) {
            $table->foreignId('user_id')->primary()->constrained()->cascadeOnDelete();
            $table->char('phone_ref', 64)->nullable();
            $table->boolean('push')->default(true);
            $table->timestamp('updated_at');
        });
        Schema::create('einvoice_alerts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('approval_id')->nullable()->constrained('einvoice_approvals')->cascadeOnDelete();
            $table->boolean('admin');
            $table->string('kind', 24);
            $table->string('event', 32);
            $table->string('channel', 10);
            $table->string('status', 12)->default('pending');
            $table->char('dedup', 64)->unique();
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->timestamp('due_at');
            $table->timestamps();
            $table->index(['status', 'due_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('einvoice_alerts');
        Schema::dropIfExists('einvoice_contacts');
        Schema::dropIfExists('einvoice_alert_settings');
        Schema::table('einvoice_approvals', fn (Blueprint $table) => $table->dropIndex('fx_daily_usage'));
        Schema::table('einvoice_trust_events', fn (Blueprint $table) => $table->dropColumn('daily_limit'));
    }
};

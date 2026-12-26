<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['security_alert_deliveries', 'principal_notices'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->timestamp('sms_attempted_at')->nullable();
                $table->string('push_status', 16)->default('off');
            });
        }
        Schema::create('principal_push_devices', function (Blueprint $table) {
            $table->foreignUuid('device_id')->primary()->constrained('principal_devices')->cascadeOnDelete();
            $table->string('endpoint_hash', 64)->unique();
            $table->text('subscription');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('principal_push_devices');
        foreach (['security_alert_deliveries', 'principal_notices'] as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->dropColumn(['push_status', 'sms_attempted_at']));
        }
    }
};

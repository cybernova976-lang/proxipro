<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('security_traffic_minutes', function (Blueprint $table) {
            $table->unsignedBigInteger('minute')->primary();
            foreach (['requests', 'probes', 'blocked', 'escalated', 'errors', 'refusals', 'devices', 'omitted'] as $metric) {
                $table->unsignedInteger($metric)->default(0);
            }
            $table->boolean('partial')->default(false);
        });

        Schema::create('security_incident_windows', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('minute')->index();
            $table->char('source', 24);
            $table->unique(['source', 'minute']);
            $table->dateTime('first_seen');
            $table->dateTime('last_seen');
            $table->unsignedTinyInteger('severity');
            foreach (['requests', 'paths', 'peak', 'probes', 'blocked', 'escalated', 'missing', 'errors',
                'ok', 'protected_ok', 'admin_ok', 'logins', 'refusals', 'auth_limits', 'global_limits'] as $metric) {
                $table->unsignedInteger($metric)->default(0);
            }
            $table->dateTime('reviewed_at')->nullable();
            $table->unsignedBigInteger('reviewed_by')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('security_incident_windows');
        Schema::dropIfExists('security_traffic_minutes');
    }
};

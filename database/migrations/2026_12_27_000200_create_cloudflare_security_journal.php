<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('security_cloudflare_events', function (Blueprint $table) {
            $table->id();
            $table->char('fingerprint', 64)->unique();
            $table->dateTime('occurred_at')->index();
            $table->string('action', 12);
            $table->string('service', 20);
            $table->string('area', 20);
            $table->dateTime('reviewed_at')->nullable();
            $table->unsignedBigInteger('reviewed_by')->nullable();
            $table->index(['action', 'service', 'area'], 'cf_event_group');
        });

        Schema::create('security_cloudflare_sync', function (Blueprint $table) {
            $table->unsignedTinyInteger('id')->primary();
            $table->dateTime('attempted_at')->nullable();
            $table->dateTime('succeeded_at')->nullable();
            $table->dateTime('through')->nullable();
            $table->dateTime('incomplete_until')->nullable();
            $table->string('error', 32)->nullable();
            $table->dateTime('imported_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('security_cloudflare_sync');
        Schema::dropIfExists('security_cloudflare_events');
    }
};

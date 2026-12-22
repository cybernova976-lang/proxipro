<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('super_pdp_connections', function (Blueprint $table) {
            $table->boolean('auto_sync')->default(false);
            $table->unsignedBigInteger('incoming_cursor')->default(0);
            $table->unsignedBigInteger('event_cursor')->default(0);
            $table->boolean('more')->default(false);
            $table->timestamp('synced_at')->nullable();
            $table->unsignedSmallInteger('failures')->default(0);
            $table->timestamp('retry_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('super_pdp_connections', function (Blueprint $table) {
            $table->dropColumn(['auto_sync', 'incoming_cursor', 'event_cursor', 'more', 'synced_at', 'failures', 'retry_at']);
        });
    }
};

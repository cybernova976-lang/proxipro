<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('user_presence_leases', function (Blueprint $table) {
            $table->string('page_key', 80)->nullable();
            $table->unsignedBigInteger('activated_ms')->nullable();
            $table->timestamp('online_since')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('user_presence_leases', function (Blueprint $table) {
            $table->dropColumn(['page_key', 'activated_ms', 'online_since']);
        });
    }
};

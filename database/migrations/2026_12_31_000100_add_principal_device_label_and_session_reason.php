<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('principal_devices', function (Blueprint $table) {
            $table->string('label', 48)->nullable();
        });
        Schema::table('principal_sessions', function (Blueprint $table) {
            $table->string('verification_reason', 32)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('principal_sessions', function (Blueprint $table) {
            $table->dropColumn('verification_reason');
        });
        Schema::table('principal_devices', function (Blueprint $table) {
            $table->dropColumn('label');
        });
    }
};

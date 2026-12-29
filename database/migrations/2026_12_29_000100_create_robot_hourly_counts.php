<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('robot_hourly_counts', function (Blueprint $table) {
            $table->dateTime('hour_utc')->primary();
            $table->unsignedBigInteger('named_hits');
            $table->unsignedBigInteger('verified_hits');
            $table->unsignedBigInteger('unknown_hits');
            $table->unsignedBigInteger('mismatch_hits');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('robot_hourly_counts');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('offers_subscribed')->default(false);
        });

        Schema::create('tool_download_limits', function (Blueprint $table) {
            $table->char('owner', 64)->primary();
            $table->text('documents')->nullable();
            $table->text('conversions')->nullable();
            $table->text('daily')->nullable();
            $table->date('day')->nullable();
            $table->timestamp('expires_at')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tool_download_limits');
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('offers_subscribed');
        });
    }
};

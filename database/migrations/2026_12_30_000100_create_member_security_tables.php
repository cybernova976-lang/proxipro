<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('account_observations', function (Blueprint $table) {
            $table->foreignId('user_id')->primary()->constrained()->cascadeOnDelete();
            $table->foreignId('started_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('started_at');
            $table->timestamp('expires_at')->index();
        });

        // One counter per subject, action and UTC minute. No content, target,
        // search terms, IP address, user agent or device identifier.
        Schema::create('account_guard_minutes', function (Blueprint $table) {
            $table->string('bucket', 80)->primary();
            $table->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('kind', 32);
            $table->unsignedInteger('hits');
            $table->timestamp('last_at')->index();
            $table->index(['user_id', 'last_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('account_guard_minutes');
        Schema::dropIfExists('account_observations');
    }
};

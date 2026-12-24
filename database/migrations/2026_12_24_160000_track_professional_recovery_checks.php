<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('professional_recovery_checks', function (Blueprint $table) {
            $table->id();
            $table->char('target', 64)->index();
            $table->foreignId('run_id')->nullable()->constrained('professional_backup_runs')->nullOnDelete();
            $table->timestamp('started_at');
            $table->timestamp('finished_at')->nullable();
            $table->unsignedBigInteger('documents')->default(0);
            $table->boolean('passed')->default(false);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('professional_recovery_checks');
    }
};

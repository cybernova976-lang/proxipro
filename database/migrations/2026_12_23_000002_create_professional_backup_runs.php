<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('professional_backup_runs', function (Blueprint $table) {
            $table->id();
            $table->char('target', 64)->index();
            $table->timestamp('started_at');
            $table->timestamp('finished_at')->nullable();
            $table->string('inventory')->nullable();
            $table->unsignedBigInteger('documents')->default(0);
            $table->unsignedBigInteger('added')->default(0);
            $table->unsignedBigInteger('bytes')->default(0);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('professional_backup_runs');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('professional_files', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 20);
            $table->string('source_key', 40);
            $table->string('origin', 20);
            $table->char('digest', 64);
            $table->longText('content');
            $table->timestamps();
            $table->unique(['user_id', 'kind', 'source_key'], 'professional_source_unique');
        });

        Schema::create('professional_archive_checks', function (Blueprint $table) {
            $table->id();
            $table->timestamp('checked_at');
            $table->unsignedBigInteger('copies');
            $table->unsignedBigInteger('originals');
            $table->unsignedBigInteger('failed');
            $table->unsignedBigInteger('missing');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('professional_archive_checks');
        Schema::dropIfExists('professional_files');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pdf_form_drafts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('revision')->default(0);
            $table->text('name');
            $table->unsignedTinyInteger('page')->default(0);
            $table->unsignedTinyInteger('pages');
            $table->mediumText('answers')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'updated_at']);
            $table->index('updated_at');
        });
        Schema::create('pdf_form_parts', function (Blueprint $table) {
            $table->foreignUuid('draft_id')->constrained('pdf_form_drafts')->cascadeOnDelete();
            $table->string('asset', 36);
            $table->unsignedTinyInteger('part');
            $table->unsignedInteger('size');
            $table->mediumText('content');
            $table->primary(['draft_id', 'asset', 'part']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pdf_form_parts');
        Schema::dropIfExists('pdf_form_drafts');
    }
};

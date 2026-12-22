<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('accountant_accesses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('owner_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('reader_id')->nullable()->constrained('users')->cascadeOnDelete();
            $table->text('recipient');
            $table->char('code_digest', 64)->nullable()->unique();
            $table->string('scope', 10);
            $table->date('from_date');
            $table->date('to_date');
            $table->timestamp('expires_at');
            $table->timestamp('accepted_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamp('last_download_at')->nullable();
            $table->timestamps();
        });
        Schema::create('accountant_questions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('access_id')->constrained('accountant_accesses')->cascadeOnDelete();
            $table->string('kind', 10);
            $table->unsignedBigInteger('item_id');
            $table->text('question');
            $table->text('answer')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('accountant_questions');
        Schema::dropIfExists('accountant_accesses');
    }
};

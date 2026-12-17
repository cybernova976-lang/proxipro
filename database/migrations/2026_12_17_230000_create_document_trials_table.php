<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('document_trials', function (Blueprint $table) {
            $table->foreignId('user_id')->primary()->constrained()->cascadeOnDelete();
            $table->timestamp('started_at')->index();
            $table->string('source', 24)->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('document_trials');
    }
};

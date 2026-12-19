<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('photo_projects', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name', 100);
            $table->unsignedInteger('revision');
            $table->unsignedInteger('width');
            $table->unsignedInteger('height');
            $table->unsignedInteger('layer_count');
            $table->string('directory');
            $table->mediumText('thumbnail');
            $table->json('manifest');
            $table->json('publications')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'updated_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('photo_projects');
    }
};

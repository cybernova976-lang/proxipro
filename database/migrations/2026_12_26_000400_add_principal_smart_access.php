<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('principal_factors', function (Blueprint $table) {
            // Existing enrollments keep verification on every sign-in.
            $table->boolean('smart')->default(false);
        });

        Schema::create('principal_passkeys', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('credential_hash', 64)->unique();
            $table->text('credential');
            $table->string('label', 80);
            $table->timestamp('last_used_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('principal_passkeys');
        Schema::table('principal_factors', fn (Blueprint $table) => $table->dropColumn('smart'));
    }
};

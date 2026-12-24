<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('publisher_workspaces', function (Blueprint $table) {
            $table->id();
            $table->string('siret', 14)->unique();
            $table->string('company_name');
            $table->string('address');
            $table->string('postal_code', 10);
            $table->string('city');
            $table->string('country');
            $table->text('invited_email')->nullable();
            $table->string('code_hash')->nullable();
            $table->unsignedSmallInteger('failures')->default(0);
            $table->timestamp('expires_at')->nullable();
            $table->foreignId('user_id')->nullable()->unique()->constrained()->nullOnDelete();
            $table->timestamp('activated_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('publisher_workspaces');
    }
};

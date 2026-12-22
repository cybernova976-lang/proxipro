<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('super_pdp_connections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('client_id');
            $table->char('siren', 9);
            // Only a verified authorisation may reserve a legal entity.
            $table->char('verified_siren', 9)->nullable()->unique();
            $table->unsignedBigInteger('company_id')->nullable()->unique();
            $table->text('company_name')->nullable();
            $table->longText('tokens')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->string('identity_status', 32)->default('not_verified');
            $table->string('company_status', 32)->default('not_verified');
            $table->text('addresses')->nullable();
            $table->timestamp('checked_at')->nullable();
            $table->timestamp('disabled_at')->nullable();
            $table->boolean('request_reception')->default(false);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('super_pdp_connections');
    }
};

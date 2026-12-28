<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('guest_presence_leases', function (Blueprint $table) {
            $table->char('session_key', 64);
            $table->uuid('tab_id');
            $table->unsignedInteger('sequence');
            $table->string('page_key', 80)->nullable();
            $table->unsignedBigInteger('expires_ms')->index();
            $table->primary(['session_key', 'tab_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('guest_presence_leases');
    }
};

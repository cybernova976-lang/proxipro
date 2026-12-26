<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('account_security_events', function (Blueprint $table) {
            $table->string('agent_key', 24)->nullable();
            $table->string('visit_bucket', 72)->nullable()->unique();
            $table->unsignedInteger('hit_count')->default(1);
        });
    }

    public function down(): void
    {
        Schema::table('account_security_events', function (Blueprint $table) {
            $table->dropUnique(['visit_bucket']);
            $table->dropColumn(['agent_key', 'visit_bucket', 'hit_count']);
        });
    }
};

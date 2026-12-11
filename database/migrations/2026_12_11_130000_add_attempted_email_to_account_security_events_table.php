<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('account_security_events', function (Blueprint $table) {
            $table->text('attempted_email')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('account_security_events', function (Blueprint $table) {
            $table->dropColumn('attempted_email');
        });
    }
};

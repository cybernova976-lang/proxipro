<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('account_security_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('action', 24);
            $table->string('method', 24);
            $table->string('outcome', 24);
            $table->timestamp('occurred_at')->index();
            $table->index(['user_id', 'occurred_at']);
        });

        DB::table('account_security_events')->insertUsing(
            ['user_id', 'action', 'method', 'outcome', 'occurred_at'],
            DB::table('user_logins')->selectRaw("user_id, 'login', method, 'success', logged_in_at")
                ->where('logged_in_at', '>=', now('UTC')->subHours(48))
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('account_security_events');
    }
};

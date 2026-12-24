<?php

use Carbon\CarbonImmutable;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('einvoice_first_checks', function (Blueprint $table) {
            $table->unsignedBigInteger('company_id')->primary();
            $table->char('siren', 9);
            $table->char('month', 7)->index();
        });

        // Older links have no immutable date for the first successful check.
        DB::table('super_pdp_connections')->whereNotNull('company_id')
            ->whereColumn('verified_siren', 'siren')->orderBy('id')
            ->select(['company_id', 'siren', 'created_at'])->chunk(200, function ($links) {
                DB::table('einvoice_first_checks')->insertOrIgnore($links->map(fn ($link) => [
                    'company_id' => $link->company_id, 'siren' => $link->siren,
                    'month' => CarbonImmutable::parse($link->created_at, 'UTC')->tz('Europe/Paris')->format('Y-m'),
                ])->all());
            });

        Schema::create('einvoice_commercial_rules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedBigInteger('previous')->unique();
            $table->unsignedInteger('budget_cents');
            $table->json('plans');
            $table->timestamp('created_at');
        });
        Schema::table('einvoice_grants', function (Blueprint $table) {
            $table->char('commercial_ref', 64)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('einvoice_grants', function (Blueprint $table) {
            $table->dropColumn('commercial_ref');
        });
        Schema::dropIfExists('einvoice_commercial_rules');
        Schema::dropIfExists('einvoice_first_checks');
    }
};

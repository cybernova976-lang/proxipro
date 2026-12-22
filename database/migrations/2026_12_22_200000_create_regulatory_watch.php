<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('regulatory_sources', function (Blueprint $table) {
            $table->string('topic', 40)->primary();
            $table->timestamp('checked_at')->nullable();
            $table->timestamp('succeeded_at')->nullable();
            $table->string('issue')->nullable();
            $table->json('snapshot')->nullable();
        });

        Schema::create('regulatory_events', function (Blueprint $table) {
            $table->id();
            $table->string('topic', 40);
            $table->string('state', 20)->index();
            $table->string('period', 7)->nullable();
            $table->unsignedSmallInteger('rate')->nullable();
            $table->string('reference', 512)->nullable();
            $table->text('summary');
            $table->text('note')->nullable();
            $table->unsignedBigInteger('reviewer_id')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();
            $table->index(['period', 'state', 'id']);
        });

        foreach (array_keys(config('regulations')) as $topic) {
            DB::table('regulatory_sources')->insert(['topic' => $topic]);
        }
        foreach (config('commercial.legal_interest') as $period => [$rate, $url]) {
            DB::table('regulatory_events')->insert([
                'topic' => 'interest', 'state' => 'configured', 'period' => $period, 'rate' => $rate,
                'reference' => $url, 'summary' => 'Taux déjà configuré avant la mise en place de la veille.',
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('regulatory_events');
        Schema::dropIfExists('regulatory_sources');
    }
};

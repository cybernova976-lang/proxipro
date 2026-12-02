<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Résultats des campagnes de publicité : un compteur par jour, par campagne
 * et par événement. Aucun compte, aucune adresse IP, aucun identifiant de clic.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('campaign_daily_metrics', function (Blueprint $table) {
            $table->id();
            $table->date('metric_date');
            $table->string('event_name', 30);
            $table->string('source', 40);
            $table->string('medium', 40)->default('');
            $table->string('campaign', 60)->default('');
            $table->string('term', 60)->default('');
            $table->unsignedBigInteger('count')->default(0);
            $table->timestamps();

            $table->unique(
                ['metric_date', 'event_name', 'source', 'medium', 'campaign', 'term'],
                'campaign_daily_metric_dimensions_unique'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('campaign_daily_metrics');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Origine d'une vue de profil, quand elle est connue (« qr » : le visiteur a
 * scanné le QR code du prestataire). Les vues déjà enregistrées restent sans
 * origine : on ne leur en invente pas.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('profile_views', function (Blueprint $table) {
            $table->string('source', 20)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('profile_views', function (Blueprint $table) {
            $table->dropColumn('source');
        });
    }
};

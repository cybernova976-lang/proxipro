<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Preuve de l'acceptation des conditions d'utilisation, même quand
 * l'administrateur n'a publié aucune version : date, texte accepté (version
 * publiée ou date de mise à jour du texte) et adresse IP. Aucune valeur n'est
 * reconstituée pour les comptes existants : seules les acceptations faites à
 * partir de maintenant sont enregistrées.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('terms_accepted_at')->nullable();
            $table->string('terms_accepted_version', 32)->nullable();
            $table->string('terms_accepted_ip', 45)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['terms_accepted_at', 'terms_accepted_version', 'terms_accepted_ip']);
        });
    }
};

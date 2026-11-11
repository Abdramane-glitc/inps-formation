<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Heures souhaitées dans la demande de formation (10/11/2026) : facultatives, elles sont reprises
 * comme horaires de la formation quand la RH accepte et programme la demande.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('besoins_formation', function (Blueprint $t) {
            if (! Schema::hasColumn('besoins_formation', 'heure_debut_souhaitee')) {
                $t->time('heure_debut_souhaitee')->nullable()->after('periode_souhaitee');
                $t->time('heure_fin_souhaitee')->nullable()->after('heure_debut_souhaitee');
            }
        });
    }

    public function down(): void
    {
        Schema::table('besoins_formation', fn (Blueprint $t) => $t->dropColumn(['heure_debut_souhaitee', 'heure_fin_souhaitee']));
    }
};

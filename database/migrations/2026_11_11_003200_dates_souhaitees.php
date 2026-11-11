<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Période souhaitée choisie dans un calendrier (11/11/2026) : dates « du … au … » dans la demande. L'ancienne période en
 * texte libre (periode_souhaitee) reste en base et s'affiche pour les demandes déjà enregistrées.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('besoins_formation', function (Blueprint $t) {
            if (! Schema::hasColumn('besoins_formation', 'date_debut_souhaitee')) {
                $t->date('date_debut_souhaitee')->nullable()->after('periode_souhaitee');
                $t->date('date_fin_souhaitee')->nullable()->after('date_debut_souhaitee');
            }
        });
    }

    public function down(): void
    {
        Schema::table('besoins_formation', fn (Blueprint $t) => $t->dropColumn(['date_debut_souhaitee', 'date_fin_souhaitee']));
    }
};

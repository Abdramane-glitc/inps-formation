<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Demandes et comptes « de direction » (décision de l'utilisateur du 26/11/2026).
 *  - Une demande de formation peut venir de toute une direction : nouvelle colonne direction_id, service facultatif.
 *    La direction des demandes existantes est reprise de leur service : aucune demande existante ne change.
 *  - Un compte peut être rattaché à une direction sans service (un directeur) : la colonne users.direction_id existe déjà.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('besoins_formation', 'direction_id')) {
            Schema::table('besoins_formation', function (Blueprint $t) {
                $t->foreignId('direction_id')->nullable()->after('service_id')->constrained('directions')->restrictOnDelete();
                $t->index(['direction_id', 'annee']);
            });
        }
        Schema::table('besoins_formation', function (Blueprint $t) {
            $t->unsignedBigInteger('service_id')->nullable()->change();
        });

        // Reprise : la direction de chaque demande existante est celle de son service
        DB::table('besoins_formation')->whereNull('direction_id')->whereNotNull('service_id')->update([
            'direction_id' => DB::raw('(select s.direction_id from services s where s.id = besoins_formation.service_id)'),
        ]);

        // Comptes existants rattachés à un service sans direction renseignée : direction reprise du service
        DB::table('users')->whereNull('direction_id')->whereNotNull('service_id')->update([
            'direction_id' => DB::raw('(select s.direction_id from services s where s.id = users.service_id)'),
        ]);
    }

    public function down(): void
    {
        // Le service redevient obligatoire seulement si aucune demande « de toute une direction » n'existe.
        if (! DB::table('besoins_formation')->whereNull('service_id')->exists()) {
            Schema::table('besoins_formation', function (Blueprint $t) {
                $t->unsignedBigInteger('service_id')->nullable(false)->change();
            });
        }
        if (Schema::hasColumn('besoins_formation', 'direction_id')) {
            Schema::table('besoins_formation', function (Blueprint $t) {
                $t->dropForeign(['direction_id']);
                $t->dropIndex(['direction_id', 'annee']);
                $t->dropColumn('direction_id');
            });
        }
    }
};

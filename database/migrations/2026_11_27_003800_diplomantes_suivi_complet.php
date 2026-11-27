<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Suivi complet des formations diplômantes (décision de l'utilisateur du 27/11/2026), d'après le modèle de l'INPS
 * « liste de suivi des agents en formation diplômante » : filière, dates, montants (FCFA), progression, mention,
 * autorisation. Tous les champs sont facultatifs ; les fiches existantes ne changent pas.
 * La contribution de l'agent n'est pas stockée : elle est calculée (coût total − prise en charge INPS).
 * La prise en charge (type) devient facultative : elle peut être déduite des montants, ou rester inconnue à l'import.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('formations_diplomantes', function (Blueprint $t) {
            if (! Schema::hasColumn('formations_diplomantes', 'domaine')) {
                $t->string('domaine', 190)->nullable()->after('intitule');
                $t->date('date_debut')->nullable()->after('annee_debut');
                $t->date('date_fin_prevue')->nullable()->after('date_debut');
                $t->unsignedBigInteger('cout_total')->nullable()->after('prise_en_charge');
                $t->unsignedBigInteger('prise_en_charge_inps')->nullable()->after('cout_total');
                $t->unsignedTinyInteger('progression')->nullable()->after('situation');
                $t->string('mention', 20)->nullable()->after('progression');
                $t->string('autorisation_reference', 120)->nullable()->after('date_obtention');
                $t->date('autorisation_date')->nullable()->after('autorisation_reference');
            }
            $t->string('prise_en_charge', 20)->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('formations_diplomantes', function (Blueprint $t) {
            if (Schema::hasColumn('formations_diplomantes', 'domaine')) {
                $t->dropColumn(['domaine', 'date_debut', 'date_fin_prevue', 'cout_total', 'prise_en_charge_inps', 'progression', 'mention',
                    'autorisation_reference', 'autorisation_date']);
            }
        });
        // prise_en_charge reste facultative : des fiches importées peuvent ne pas l'avoir.
    }
};

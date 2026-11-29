<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/**
 * Retrait des tables abandonnées (décision de l'utilisateur du 29/11/2026). Aucun écran ni aucun traitement ne les utilise :
 *  - ancien plan de formation à circuit de validation (retiré en 1.3.0) : plans_formation, plan_versions, plan_actions,
 *    circuits_validation, etapes_validation, et la colonne actions_formation.plan_id qui y renvoyait ;
 *  - dépenses (retirées en 1.4.0) : depenses ;
 *  - avis des participants (retiré en 2.2.0) : evaluations_satisfaction ;
 *  - corrections de présence jour par jour (retirées en 1.5.0) : presence_corrections.
 * Par prudence, le contenu de chaque table non vide est d'abord archivé (JSON) dans
 * storage/app/private/archives/tables-retirees-AAAAMMJJ/, inclus dans les sauvegardes. La suppression n'est pas réversible :
 * pour retrouver des données, utiliser cette archive ou une sauvegarde antérieure.
 */
return new class extends Migration
{
    private const TABLES = ['plan_actions', 'plan_versions', 'plans_formation', 'etapes_validation', 'circuits_validation',
        'depenses', 'evaluations_satisfaction', 'presence_corrections'];

    public function up(): void
    {
        $dossier = 'archives/tables-retirees-'.now()->format('Ymd');
        foreach (self::TABLES as $t) {
            if (Schema::hasTable($t) && DB::table($t)->exists()) {
                Storage::disk('prive')->put("{$dossier}/{$t}.json", json_encode(DB::table($t)->get(), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
            }
        }
        if (Schema::hasColumn('actions_formation', 'plan_id')) {
            Schema::table('actions_formation', function (Blueprint $t) {
                $t->dropForeign(['plan_id']);
                $t->dropIndex(['plan_id', 'plan_action_code']);
                $t->dropColumn(['plan_id', 'plan_action_code']);
            });
        }
        Schema::disableForeignKeyConstraints();
        foreach (self::TABLES as $t) {
            Schema::dropIfExists($t);
        }
        Schema::enableForeignKeyConstraints();
    }

    public function down(): void
    {
        // Non réversible : les tables retirées ne servaient plus ; leur contenu est dans l'archive JSON.
    }
};

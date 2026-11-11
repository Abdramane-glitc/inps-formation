<?php

use App\Support\CataloguePermissions;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Gestion des stages (11/11/2026, service SFPPS de la DRH), d'après le programme de stage et la fiche d'évaluation de l'INPS :
 * demande reçue → acceptée (programme) ou refusée → stage par structure → rapport → évaluation (saisie par la RH) → attestation.
 * Un stagiaire n'est pas un agent : ses informations sont sur la fiche du stage.
 */
return new class extends Migration
{
    /** [clé, valeur, type, libellé, aide] — les noms des signataires et les contacts restent à remplir dans Paramètres. */
    private const PARAMETRES = [
        ['stages.service', 'Service de la Formation Professionnelle, de Perfectionnement et des Stages (SFPPS)', 'string', 'Service chargé des stages', 'Écrit en haut du programme de stage et de la fiche d\'évaluation.'],
        ['stages.contacts', null, 'string', 'Contacts du service des stages', 'Écrits en bas des documents de stage, ex. « 76 00 00 00 / 66 00 00 00 ».'],
        ['stages.delai_rapport_jours', '30', 'int', 'Délai de dépôt du rapport (jours après la fin)', 'Au-delà, le rapport est signalé « en retard ».'],
        ['stages.signataire_1_titre', 'LE CHEF DE SERVICE DE LA FORMATION PROFESSIONNELLE, DE PERFECTIONNEMENT ET DES STAGES', 'string', 'Programme de stage — titre du signataire de gauche', null],
        ['stages.signataire_1_nom', null, 'string', 'Programme de stage — nom du signataire de gauche', 'Ex. « Monsieur … ».'],
        ['stages.signataire_2_titre', 'LA DIRECTRICE ADJOINTE DES RESSOURCES HUMAINES', 'string', 'Programme de stage — titre du signataire de droite', null],
        ['stages.signataire_2_nom', null, 'string', 'Programme de stage — nom du signataire de droite', 'Ex. « Madame … ».'],
        ['stages.ampliations', "DRH\nIntéressé(e)\nChrono", 'text', 'Programme de stage — ampliations', 'Une ligne par destinataire ; les structures d\'accueil sont ajoutées automatiquement.'],
    ];

    public function up(): void
    {
        Schema::create('stages', function (Blueprint $t) {
            $t->id();
            $t->string('reference', 30)->unique();                 // STG-AAAA-NNNN
            $t->string('statut', 20)->default('recue');             // recue, acceptee, refusee, annulee
            $t->string('type', 30)->default('stage');               // stage, perfectionnement, fin_etudes
            // Stagiaire
            $t->string('civilite', 5)->nullable();
            $t->string('nom', 120);
            $t->string('prenom', 150);
            $t->string('telephone', 40)->nullable();
            $t->string('email', 190)->nullable();
            $t->string('niveau_etude', 120)->nullable();
            $t->string('filiere', 190)->nullable();
            $t->string('etablissement', 255)->nullable();
            // Demande
            $t->date('date_demande');
            $t->text('observations')->nullable();
            $t->date('date_programme')->nullable();                 // date du programme de stage (acceptation)
            $t->text('motif')->nullable();                          // motif du refus ou de l'annulation
            $t->timestamp('decide_le')->nullable();
            $t->foreignId('decide_par')->nullable()->constrained('users')->nullOnDelete();
            // Période (min / max des affectations)
            $t->date('date_debut')->nullable();
            $t->date('date_fin')->nullable();
            // Rapport et attestation
            $t->date('rapport_depose_le')->nullable();
            $t->string('attestation_reference', 30)->nullable()->unique();
            $t->date('attestation_le')->nullable();
            $t->foreignId('attestation_par')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('cree_par')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('modifie_par')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->index(['statut', 'date_debut']);
            $t->index(['nom', 'prenom']);
        });

        Schema::create('stage_affectations', function (Blueprint $t) {
            $t->id();
            $t->foreignId('stage_id')->constrained('stages')->cascadeOnDelete();
            $t->unsignedTinyInteger('ordre')->default(1);
            $t->foreignId('direction_id')->nullable()->constrained('directions')->nullOnDelete();
            $t->foreignId('service_id')->nullable()->constrained('services')->nullOnDelete();
            $t->string('structure', 190)->nullable();               // structure hors référentiel (agence, centre…)
            $t->date('date_debut');
            $t->date('date_fin');
            $t->string('encadreur', 190)->nullable();
            $t->timestamps();
        });

        Schema::create('stage_evaluations', function (Blueprint $t) {
            $t->id();
            $t->foreignId('stage_id')->unique()->constrained('stages')->cascadeOnDelete();
            $t->string('encadreur', 190)->nullable();
            $t->json('notes');                                      // critère => [note sur 5, appréciation]
            $t->text('points_forts')->nullable();
            $t->text('points_ameliorer')->nullable();
            $t->text('avis_global')->nullable();
            $t->string('appreciation', 30);
            $t->date('date_evaluation')->nullable();
            $t->foreignId('saisie_par')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });

        $maintenant = now();
        [$module, $libelle, $sensible] = CataloguePermissions::PERMISSIONS['stages.gerer'];
        DB::table('permissions')->updateOrInsert(['code' => 'stages.gerer'], ['module' => $module, 'libelle' => $libelle, 'sensible' => $sensible, 'created_at' => $maintenant, 'updated_at' => $maintenant]);
        $pid = DB::table('permissions')->where('code', 'stages.gerer')->value('id');
        foreach (DB::table('roles')->whereIn('code', ['dsi', 'responsable_drh'])->pluck('id') as $rid) {
            DB::table('permission_role')->insertOrIgnore(['role_id' => $rid, 'permission_id' => $pid]);
        }
        foreach (self::PARAMETRES as [$cle, $valeur, $type, $libelleP, $aide]) {
            DB::table('parametres')->insertOrIgnore(['cle' => $cle, 'valeur' => $valeur, 'type' => $type, 'groupe' => 'stages',
                'libelle' => $libelleP, 'aide' => $aide, 'a_valider_inps' => false, 'created_at' => $maintenant, 'updated_at' => $maintenant]);
        }
        Cache::forget('parametres.tous');
        Cache::forget('personnalisations');
    }

    public function down(): void
    {
        DB::table('permissions')->where('code', 'stages.gerer')->delete();
        DB::table('parametres')->whereIn('cle', array_column(self::PARAMETRES, 0))->delete();
        Schema::dropIfExists('stage_evaluations');
        Schema::dropIfExists('stage_affectations');
        Schema::dropIfExists('stages');
        Cache::forget('parametres.tous');
    }
};

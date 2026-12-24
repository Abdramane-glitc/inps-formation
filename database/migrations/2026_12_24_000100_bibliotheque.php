<?php

use App\Support\CataloguePermissions;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 24/12/2026 : bibliothèque numérique (étape 1). Documents de l'INPS (guides, manuels, supports de formation, rapports…)
 * consultables par tout le personnel, ajoutés et publiés par la RH. Le fichier lui-même est rangé dans la table
 * « documents » existante (disque privé, type vérifié, empreinte) ; la ressource pointe vers sa version actuelle.
 */
return new class extends Migration
{
    private const TYPES = [
        'livre' => 'Livre / ouvrage', 'guide' => 'Guide', 'manuel' => 'Manuel de procédures',
        'support' => 'Support de formation', 'rapport' => 'Rapport', 'texte' => 'Texte réglementaire',
        'modele' => 'Modèle de document', 'autre' => 'Autre',
    ];

    private const DROITS = [
        'bibliotheque.consulter' => ['dsi', 'responsable_drh', 'chef_service', 'agent'],
        'bibliotheque.gerer' => ['dsi', 'responsable_drh'],
    ];

    public function up(): void
    {
        Schema::create('ressources', function (Blueprint $t) {
            $t->id();
            $t->string('titre', 255);
            $t->string('auteur', 255)->nullable(); // auteur ou service producteur
            $t->unsignedSmallInteger('annee')->nullable();
            $t->foreignId('type_id')->nullable()->constrained('nomenclatures')->nullOnDelete();
            $t->foreignId('domaine_id')->nullable()->constrained('domaines')->nullOnDelete();
            $t->text('resume')->nullable();
            $t->string('mots_cles', 500)->nullable();
            $t->string('statut', 20)->default('brouillon')->index(); // brouillon | publiee | archivee
            $t->foreignId('document_id')->nullable()->constrained('documents')->nullOnDelete(); // version actuelle du fichier
            $t->timestamp('publiee_le')->nullable()->index();
            $t->foreignId('publiee_par')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('cree_par')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->softDeletes();
        });

        $maintenant = now();
        $o = 1;
        foreach (self::TYPES as $code => $libelle) {
            DB::table('nomenclatures')->insertOrIgnore(['type' => 'type_ressource', 'code' => $code, 'libelle' => $libelle, 'ordre' => $o++, 'actif' => true, 'created_at' => $maintenant, 'updated_at' => $maintenant]);
        }

        foreach (self::DROITS as $code => $roles) {
            [$module, $libelle, $sensible] = CataloguePermissions::PERMISSIONS[$code];
            DB::table('permissions')->updateOrInsert(['code' => $code], ['module' => $module, 'libelle' => $libelle, 'sensible' => $sensible, 'created_at' => $maintenant, 'updated_at' => $maintenant]);
            $pid = DB::table('permissions')->where('code', $code)->value('id');
            foreach (DB::table('roles')->whereIn('code', $roles)->pluck('id') as $rid) {
                DB::table('permission_role')->insertOrIgnore(['role_id' => $rid, 'permission_id' => $pid]);
            }
        }

        DB::table('parametres')->insertOrIgnore([
            'cle' => 'bibliotheque.taille_max_mo', 'valeur' => '50', 'type' => 'int', 'groupe' => 'bibliotheque',
            'libelle' => 'Taille maximale d\'un document de la bibliothèque (Mo)',
            'aide' => 'Le serveur doit aussi l\'accepter : réglages PHP upload_max_filesize et post_max_size.',
            'a_valider_inps' => false, 'created_at' => $maintenant, 'updated_at' => $maintenant,
        ]);
        Cache::forget('parametres.tous');
        Cache::forget('personnalisations');
    }

    public function down(): void
    {
        Schema::dropIfExists('ressources');
        foreach (array_keys(self::DROITS) as $code) {
            $pid = DB::table('permissions')->where('code', $code)->value('id');
            if ($pid) {
                DB::table('permission_role')->where('permission_id', $pid)->delete();
                DB::table('permissions')->where('id', $pid)->delete();
            }
        }
        DB::table('nomenclatures')->where('type', 'type_ressource')->delete();
        DB::table('parametres')->where('cle', 'bibliotheque.taille_max_mo')->delete();
        Cache::forget('parametres.tous');
    }
};

<?php

use App\Support\CataloguePermissions;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 14/12/2026 : fiche individuelle de profil professionnel (reprend le formulaire Google de la DRH).
 * Une fiche par agent : il la remplit dans « Mon espace », la RH la vérifie. Les listes (diplômes, parcours,
 * formations continues, compétences, besoins) sont rangées en JSON dans la fiche.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fiches_profil', function (Blueprint $t) {
            $t->id();
            $t->foreignId('agent_id')->unique()->constrained('agents')->cascadeOnDelete();
            $t->string('statut', 20)->default('brouillon')->index(); // brouillon | envoyee | a_corriger | verifiee
            // Identification déclarée par l'agent (le reste vient du référentiel du personnel)
            $t->string('localite', 120)->nullable();
            $t->string('service_division', 190)->nullable();
            $t->string('categorie_grade', 120)->nullable();
            $t->string('contact', 190)->nullable();
            $t->date('date_entree_inps')->nullable();
            $t->date('date_prise_fonction')->nullable();
            $t->json('diplomes')->nullable();
            $t->json('experiences')->nullable();
            $t->json('formations')->nullable();
            $t->json('competences')->nullable();
            $t->json('besoins')->nullable();
            $t->timestamp('envoyee_le')->nullable();
            $t->text('commentaire_rh')->nullable();
            $t->timestamp('verifiee_le')->nullable();
            $t->foreignId('verifiee_par')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });

        $maintenant = now();
        [$module, $libelle, $sensible] = CataloguePermissions::PERMISSIONS['profils.gerer'];
        DB::table('permissions')->updateOrInsert(['code' => 'profils.gerer'], ['module' => $module, 'libelle' => $libelle, 'sensible' => $sensible, 'created_at' => $maintenant, 'updated_at' => $maintenant]);
        $pid = DB::table('permissions')->where('code', 'profils.gerer')->value('id');
        foreach (DB::table('roles')->whereIn('code', ['dsi', 'responsable_drh'])->pluck('id') as $rid) {
            DB::table('permission_role')->insertOrIgnore(['role_id' => $rid, 'permission_id' => $pid]);
        }
        Cache::forget('personnalisations');
    }

    public function down(): void
    {
        Schema::dropIfExists('fiches_profil');
        $pid = DB::table('permissions')->where('code', 'profils.gerer')->value('id');
        if ($pid) {
            DB::table('permission_role')->where('permission_id', $pid)->delete();
            DB::table('permissions')->where('id', $pid)->delete();
        }
    }
};
